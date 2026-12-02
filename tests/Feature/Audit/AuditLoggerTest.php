<?php

namespace Tests\Feature\Audit;

use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * The audit foundation: who, what, when, where (IP / device), old / new,
 * reason — with secrets redacted and election entries mirrored per election.
 */
class AuditLoggerTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
    }

    public function test_records_actor_role_subject_values_ip_and_device(): void
    {
        $admin = $this->superAdmin();
        $election = Election::factory()->create();

        Route::middleware(['web', 'auth:admin'])->post('/admin/__probe/audit', function () use ($election) {
            app(AuditLogger::class)->record('elections', 'election.probe', $election,
                old: ['status' => 'draft'], new: ['status' => 'configured'], reason: 'Testing');

            return response()->noContent();
        });

        $this->actingAs($admin, 'admin')
            ->withHeaders(['User-Agent' => 'EAMS-Test-Agent/1.0'])
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/admin/__probe/audit')
            ->assertNoContent();

        $log = AdminActivityLog::query()->sole();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertSame('super_admin', $log->actor_role);
        $this->assertSame('elections', $log->module);
        $this->assertSame('election.probe', $log->action);
        $this->assertSame($election->getMorphClass(), $log->subject_type);
        $this->assertSame($election->id, $log->subject_id);
        $this->assertSame(['status' => 'draft'], $log->old_value);
        $this->assertSame(['status' => 'configured'], $log->new_value);
        $this->assertSame('Testing', $log->reason);
        $this->assertSame('203.0.113.7', $log->ip_address);
        $this->assertSame('EAMS-Test-Agent/1.0', $log->user_agent);
        $this->assertNotNull($log->created_at);
    }

    public function test_election_entries_are_mirrored_into_the_election_trail(): void
    {
        $admin = $this->superAdmin();
        $election = Election::factory()->create();
        $logger = app(AuditLogger::class);

        $logger->record('elections', 'election.probe', $election, new: ['x' => 1], electionId: $election->id, actor: $admin);
        $logger->record('admins', 'admin.probe', $admin, actor: $admin);

        $this->assertSame(2, AdminActivityLog::query()->count());
        $mirror = ElectionAuditLog::query()->sole();
        $this->assertSame($election->id, $mirror->election_id);
        $this->assertSame('election.probe', $mirror->action);
        $this->assertSame($admin->id, $mirror->actor_user_id);
    }

    public function test_secrets_and_ballot_selections_never_reach_the_trail(): void
    {
        $admin = $this->superAdmin();

        $log = app(AuditLogger::class)->record('admins', 'admin.probe', $admin,
            old: ['password' => 'Old-secret-123', 'name' => 'Before'],
            new: ['otp' => '123456', 'token' => 'tok_abc', 'nested' => ['ballot_option_id' => 42, 'note' => 'kept'], 'name' => 'After'],
            actor: $admin);

        $stored = AdminActivityLog::query()->findOrFail($log->id);
        $raw = json_encode([$stored->old_value, $stored->new_value]);

        foreach (['Old-secret-123', '123456', 'tok_abc', '"ballot_option_id":42'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        $this->assertSame('Before', $stored->old_value['name']);
        $this->assertSame('After', $stored->new_value['name']);
        $this->assertSame('kept', $stored->new_value['nested']['note']);
    }

    public function test_entries_are_append_only(): void
    {
        $admin = $this->superAdmin();
        $log = app(AuditLogger::class)->record('admins', 'admin.probe', $admin, actor: $admin);

        $this->expectException(\LogicException::class);
        $log->forceFill(['action' => 'tampered'])->save();
    }

    public function test_no_admin_action_stores_a_password_hash(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin')->post('/admin/users', [
            'name' => 'New Officer', 'email' => 'new.officer@example.org', 'role' => 'election_officer',
        ]);

        $hash = \App\Models\User::query()->where('email', 'new.officer@example.org')->value('password');
        $this->assertNotNull($hash);

        foreach (AdminActivityLog::query()->get() as $entry) {
            $this->assertStringNotContainsString($hash, json_encode($entry->getAttributes()));
        }
    }
}
