<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * SRS §3: a Verification Officer handles ASSIGNED verification tasks only.
 */
class VerificationOfficerScopeTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $verifier;

    private User $superAdmin;

    private AssignmentService $assignments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();

        $this->verifier = $this->verificationOfficer();
        $this->superAdmin = $this->superAdmin();
        $this->assignments = app(AssignmentService::class);
    }

    public function test_verifier_acts_only_on_assigned_membership_applications(): void
    {
        $assigned = Member::factory()->create();
        $other = Member::factory()->create();
        $this->assignments->assignVerificationTask($assigned, AdminAssignment::TYPE_MEMBER_VERIFICATION, $this->verifier, $this->superAdmin);

        $gate = Gate::forUser($this->verifier);
        foreach (['view', 'verify', 'approve', 'reject'] as $ability) {
            $this->assertTrue($gate->allows($ability, $assigned), $ability);
            $this->assertFalse($gate->allows($ability, $other), $ability);
        }
    }

    public function test_verifier_reviews_only_assigned_nominations_and_cannot_decide_them(): void
    {
        $assigned = Nomination::factory()->create();
        $other = Nomination::factory()->create();
        $task = $this->assignments->assignVerificationTask($assigned, AdminAssignment::TYPE_NOMINATION_REVIEW, $this->verifier, $this->superAdmin);

        $this->assertSame($assigned->election_id, $task->election_id);

        $gate = Gate::forUser($this->verifier);
        $this->assertTrue($gate->allows('review', $assigned));
        $this->assertFalse($gate->allows('review', $other));
        // Approving / rejecting nominations is an Election Officer decision.
        $this->assertFalse($gate->allows('approve', $assigned));
        $this->assertFalse($gate->allows('reject', $assigned));
    }

    public function test_a_task_of_one_type_does_not_grant_the_other(): void
    {
        $member = Member::factory()->create();
        $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $this->verifier, $this->superAdmin);

        $this->assertFalse($this->assignments->isAssignedTask($this->verifier, $member, AdminAssignment::TYPE_NOMINATION_REVIEW));
    }

    public function test_revoked_tasks_give_no_access(): void
    {
        $member = Member::factory()->create();
        $task = $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $this->verifier, $this->superAdmin);
        $this->assignments->revoke($task, $this->superAdmin, 'Reassigned');

        $this->assertFalse(Gate::forUser($this->verifier)->allows('approve', $member));
        $this->assertNotNull($task->fresh()->revoked_at);
    }

    public function test_only_active_verification_officers_can_receive_tasks(): void
    {
        $member = Member::factory()->create();

        foreach ([$this->electionOfficer(), $this->member(), $this->verificationOfficer(['account_status' => User::STATUS_INACTIVE])] as $wrong) {
            try {
                $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $wrong, $this->superAdmin);
                $this->fail('Assignment should be refused.');
            } catch (AdminActionDenied $e) {
                $this->assertSame('admin.errors.verifier_role_required', $e->messageKey);
            }
        }

        $this->assertSame(0, AdminAssignment::query()->count());
    }

    public function test_duplicate_and_unknown_task_types_are_refused(): void
    {
        $member = Member::factory()->create();
        $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $this->verifier, $this->superAdmin);

        try {
            $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_MEMBER_VERIFICATION, $this->verifier, $this->superAdmin);
            $this->fail('Duplicate must be refused.');
        } catch (AdminActionDenied $e) {
            $this->assertSame('admin.errors.already_assigned', $e->messageKey);
        }

        $this->expectExceptionObject(new AdminActionDenied('admin.errors.invalid_assignment'));
        $this->assignments->assignVerificationTask($member, AdminAssignment::TYPE_ELECTION_OFFICER, $this->verifier, $this->superAdmin);
    }

    public function test_members_see_only_their_own_records(): void
    {
        $own = Member::factory()->create();
        $foreign = Member::factory()->create();
        $owner = $own->user;

        $this->assertTrue(Gate::forUser($owner)->allows('view', $own));
        $this->assertFalse(Gate::forUser($owner)->allows('view', $foreign));
        $this->assertFalse(Gate::forUser($owner)->allows('approve', $own));

        $ownNomination = Nomination::factory()->create(['member_id' => $own->id]);
        $this->assertTrue(Gate::forUser($owner)->allows('view', $ownNomination));
        $this->assertFalse(Gate::forUser($owner)->allows('review', $ownNomination));
    }

    public function test_super_admin_is_not_limited_by_assignments(): void
    {
        $member = Member::factory()->create();
        $nomination = Nomination::factory()->create();

        $gate = Gate::forUser($this->superAdmin);
        $this->assertTrue($gate->allows('approve', $member));
        $this->assertTrue($gate->allows('approve', $nomination));
    }

    public function test_verifier_cannot_open_election_screens(): void
    {
        $this->actingAs($this->verifier, 'admin')->get('/admin/elections')->assertForbidden();
    }
}
