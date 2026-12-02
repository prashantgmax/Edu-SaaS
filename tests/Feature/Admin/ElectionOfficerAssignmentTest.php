<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\Election;
use App\Models\ElectionAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Assigning and revoking Election Officers from the election screen.
 * Assignments are audited in both the admin trail and the election trail.
 */
class ElectionOfficerAssignmentTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
        $this->election = Election::factory()->create();
    }

    public function test_super_admin_assigns_an_officer_and_both_trails_record_it(): void
    {
        $officer = $this->electionOfficer(['name' => 'Asha Verma']);

        $this->actingAs($this->admin, 'admin')
            ->get("/admin/elections/{$this->election->id}")
            ->assertOk()
            ->assertSee('Asha Verma'); // offered in the picker

        $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id, 'notes' => 'Returning officer'])
            ->assertSessionHas('status', __('admin.officers.assigned'));

        $assignment = AdminAssignment::query()->firstOrFail();
        $this->assertSame($officer->id, $assignment->user_id);
        $this->assertSame($this->election->id, $assignment->election_id);
        $this->assertSame($this->admin->id, $assignment->assigned_by_user_id);
        $this->assertSame('Returning officer', $assignment->notes);

        $log = AdminActivityLog::query()->where('action', 'election_officer.assigned')->firstOrFail();
        $this->assertSame('assignments', $log->module);
        $this->assertSame($this->election->id, $log->election_id);
        $this->assertSame($officer->id, $log->new_value['officer_user_id']);

        $electionLog = ElectionAuditLog::query()->where('election_id', $this->election->id)->firstOrFail();
        $this->assertSame('election_officer.assigned', $electionLog->action);
        $this->assertSame($this->admin->id, $electionLog->actor_user_id);

        $this->get("/admin/elections/{$this->election->id}")->assertOk()->assertSee('Asha Verma');
    }

    public function test_duplicate_assignment_is_refused(): void
    {
        $officer = $this->electionOfficer();
        $this->actingAs($this->admin, 'admin');

        $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id]);
        $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id])
            ->assertSessionHas('error', __('admin.errors.already_assigned'));

        $this->assertSame(1, AdminAssignment::query()->count());
    }

    public function test_only_active_election_officers_can_be_assigned(): void
    {
        $this->actingAs($this->admin, 'admin');

        foreach ([$this->verificationOfficer(), $this->member(), $this->superAdmin(), $this->electionOfficer(['account_status' => User::STATUS_INACTIVE])] as $wrong) {
            $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $wrong->id])
                ->assertSessionHas('error', __('admin.errors.officer_role_required'));
        }

        $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => 999999])->assertSessionHasErrors('user_id');
        $this->assertSame(0, AdminAssignment::query()->count());
    }

    public function test_revoking_keeps_the_row_and_is_audited(): void
    {
        $officer = $this->electionOfficer();
        $this->actingAs($this->admin, 'admin')->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id]);
        $assignment = AdminAssignment::query()->firstOrFail();

        $this->delete("/admin/elections/{$this->election->id}/officers/{$assignment->id}", ['reason' => 'Conflict of interest'])
            ->assertSessionHas('status', __('admin.officers.revoked'));

        $assignment->refresh();
        $this->assertNotNull($assignment->revoked_at);
        $this->assertSame($this->admin->id, $assignment->revoked_by_user_id);

        $log = AdminActivityLog::query()->where('action', 'election_officer.revoked')->firstOrFail();
        $this->assertSame('Conflict of interest', $log->reason);
        $this->assertSame(2, ElectionAuditLog::query()->where('election_id', $this->election->id)->count());

        // The officer can be assigned again later (a new row).
        $this->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id])->assertSessionHas('status');
        $this->assertSame(2, AdminAssignment::query()->count());
    }

    public function test_an_assignment_cannot_be_revoked_through_another_election(): void
    {
        $officer = $this->electionOfficer();
        $this->actingAs($this->admin, 'admin')->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $officer->id]);
        $assignment = AdminAssignment::query()->firstOrFail();
        $otherElection = Election::factory()->create();

        $this->delete("/admin/elections/{$otherElection->id}/officers/{$assignment->id}")->assertNotFound();
        $this->assertNull($assignment->fresh()->revoked_at);
    }

    public function test_super_admin_cannot_assign_themselves(): void
    {
        // A Super Admin is not an Election Officer; the role rule refuses it.
        $this->actingAs($this->admin, 'admin')
            ->post("/admin/elections/{$this->election->id}/officers", ['user_id' => $this->admin->id])
            ->assertSessionHas('error');

        $this->assertSame(0, AdminAssignment::query()->count());
    }
}
