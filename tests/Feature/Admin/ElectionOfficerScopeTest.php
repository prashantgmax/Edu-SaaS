<?php

namespace Tests\Feature\Admin;

use App\Models\Election;
use App\Models\Nomination;
use App\Models\User;
use App\Services\Admin\AssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * SRS §3: an Election Officer manages ASSIGNED elections only — on the web
 * panel and for any API-authenticated request (policies are guard-independent).
 */
class ElectionOfficerScopeTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $officer;

    private Election $assigned;

    private Election $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();

        $this->officer = $this->electionOfficer();
        $this->assigned = Election::factory()->create(['name_en' => 'Assigned Election 2027']);
        $this->other = Election::factory()->create(['name_en' => 'Unassigned Election 2027']);

        app(AssignmentService::class)->assignElectionOfficer($this->assigned, $this->officer, $this->superAdmin());
    }

    public function test_officer_lists_only_assigned_elections(): void
    {
        $this->actingAs($this->officer, 'admin')->get('/admin/elections')
            ->assertOk()
            ->assertSee('Assigned Election 2027')
            ->assertDontSee('Unassigned Election 2027');
    }

    public function test_super_admin_lists_every_election(): void
    {
        $this->actingAs($this->superAdmin(), 'admin')->get('/admin/elections')
            ->assertOk()
            ->assertSee('Assigned Election 2027')
            ->assertSee('Unassigned Election 2027');
    }

    public function test_officer_is_blocked_from_an_unassigned_election_on_the_web(): void
    {
        $this->actingAs($this->officer, 'admin');

        $this->get("/admin/elections/{$this->assigned->id}")->assertOk()->assertSee('Assigned Election 2027');
        $this->get("/admin/elections/{$this->other->id}")->assertForbidden();
    }

    public function test_officer_is_blocked_from_an_unassigned_election_through_the_api_guard(): void
    {
        // No election API exists yet (Phase 25); this probe route proves the
        // same policy decides for a Sanctum-authenticated request.
        Route::middleware(['api', 'auth:sanctum'])
            ->get('/api/v1/__probe/elections/{election}', function (Election $election) {
                Gate::authorize('update', $election);

                return response()->json(['ok' => true]);
            });

        Sanctum::actingAs($this->officer);

        $this->getJson("/api/v1/__probe/elections/{$this->assigned->id}")->assertOk();
        $this->getJson("/api/v1/__probe/elections/{$this->other->id}")->assertForbidden();
    }

    public function test_policy_scope_for_every_election_ability(): void
    {
        $gate = Gate::forUser($this->officer);

        $this->assertTrue($gate->allows('view', $this->assigned));
        $this->assertTrue($gate->allows('update', $this->assigned));
        $this->assertFalse($gate->allows('view', $this->other));
        $this->assertFalse($gate->allows('update', $this->other));

        // Not granted to officers at all (Super Admin only by default).
        $this->assertFalse($gate->allows('create', Election::class));
        $this->assertFalse($gate->allows('publish', $this->assigned));
        $this->assertFalse($gate->allows('assignOfficers', $this->assigned));
    }

    public function test_nominations_follow_the_election_scope(): void
    {
        $inScope = Nomination::factory()->create([
            'election_position_id' => \App\Models\ElectionPosition::factory()->state(['election_id' => $this->assigned->id]),
        ]);
        $outOfScope = Nomination::factory()->create([
            'election_position_id' => \App\Models\ElectionPosition::factory()->state(['election_id' => $this->other->id]),
        ]);

        $gate = Gate::forUser($this->officer);
        $this->assertTrue($gate->allows('approve', $inScope));
        $this->assertFalse($gate->allows('approve', $outOfScope));
        $this->assertFalse($gate->allows('view', $outOfScope));
    }

    public function test_revoking_the_assignment_removes_access(): void
    {
        $assignment = \App\Models\AdminAssignment::query()->where('user_id', $this->officer->id)->firstOrFail();
        app(AssignmentService::class)->revoke($assignment, $this->superAdmin());

        $this->actingAs($this->officer, 'admin')->get("/admin/elections/{$this->assigned->id}")->assertForbidden();
        $this->get('/admin/elections')->assertOk()->assertDontSee('Assigned Election 2027');
    }

    public function test_officer_cannot_assign_or_revoke_officers_even_on_an_assigned_election(): void
    {
        $colleague = $this->electionOfficer();
        $assignment = \App\Models\AdminAssignment::query()->where('user_id', $this->officer->id)->firstOrFail();

        $this->actingAs($this->officer, 'admin');
        $this->post("/admin/elections/{$this->assigned->id}/officers", ['user_id' => $colleague->id])->assertForbidden();
        $this->delete("/admin/elections/{$this->assigned->id}/officers/{$assignment->id}")->assertForbidden();

        $this->assertNull($assignment->fresh()->revoked_at);
        $this->assertFalse(app(AssignmentService::class)->isElectionOfficerFor($colleague, $this->assigned->id));
    }
}
