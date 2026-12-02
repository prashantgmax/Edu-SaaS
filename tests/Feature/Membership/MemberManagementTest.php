<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\CardService;
use App\Services\Membership\MemberManagementService;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 10: search, profile view, suspend / reactivate, profile
 * correction with audit. Every action needs its permission AND scope.
 */
class MemberManagementTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, CreatesAdmins, RefreshDatabase;

    private User $admin;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->admin = $this->superAdmin(['name' => 'Chief Admin']);
        $this->officer = $this->verificationOfficer();
    }

    private function rename(Member $member, string $name): Member
    {
        $member->forceFill(['full_name' => $name])->save();

        return $member;
    }

    /**
     * @param  list<string>  $slugs
     */
    private function grantOfficers(array $slugs): void
    {
        $role = Role::query()->where('slug', Role::VERIFICATION_OFFICER)->sole();
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $slugs)->pluck('id'));
        $this->officer = $this->officer->fresh();
    }

    private function profile(array $overrides = []): array
    {
        return $this->personalData(['address' => 'House 12, Test Colony', ...$overrides]) + ['reason' => 'Member sent a corrected certificate'];
    }

    // ---- Search and list ---------------------------------------------------

    public function test_search_finds_members_by_each_supported_value(): void
    {
        $asha = $this->rename($this->approvedMember($this->admin, null, ['email' => 'asha@example.test', 'mobile' => '+919811100001']), 'Asha Findme');
        $ravi = $this->rename($this->approvedMember($this->admin, null, ['email' => 'ravi@example.test', 'mobile' => '+919822200002']), 'Ravi Other');

        foreach (['Findme', $asha->membership_id, $asha->registration_reference, '9811100001', 'asha@example'] as $term) {
            $this->asAdmin($this->admin)->get('/admin/members?q='.urlencode($term))->assertOk()
                ->assertSee('Asha Findme')->assertDontSee('Ravi Other');
        }

        $this->get('/admin/members')->assertOk()->assertSee('Asha Findme')->assertSee('Ravi Other');
        $this->get('/admin/members?q=nobody-here')->assertOk()->assertSee(__('members.empty'));

        // Wildcards are searched literally.
        $this->get('/admin/members?q='.urlencode('%'))->assertOk()->assertSee(__('members.empty'));
        $this->get('/admin/members?q='.urlencode('_'))->assertOk()->assertSee(__('members.empty'));

        $this->assertNotNull($ravi);
    }

    public function test_status_is_the_only_filter(): void
    {
        $approved = $this->rename($this->approvedMember($this->admin), 'Approved Person');
        $submitted = $this->rename($this->submittedMember(), 'Submitted Person');

        $this->asAdmin($this->admin)->get('/admin/members?status=submitted')->assertOk()
            ->assertSee('Submitted Person')->assertDontSee('Approved Person');

        // C-05: no filtering on profile details, whatever is put in the URL.
        $this->get('/admin/members?gender_option_id='.($approved->gender_option_id + 999).'&pin_code=000000')->assertOk()
            ->assertSee('Approved Person')->assertSee('Submitted Person');

        $this->get('/admin/members?status=anything')->assertSessionHasErrors('status');
        $this->assertNotNull($submitted);
    }

    public function test_drafts_are_never_listed_or_opened(): void
    {
        $draft = $this->completeDraft($this->applicant(), MembershipPlan::factory()->free()->create());
        $this->rename($draft, 'Private Draft');

        $this->asAdmin($this->admin)->get('/admin/members')->assertOk()->assertDontSee('Private Draft');
        $this->get('/admin/members?q=Private')->assertOk()->assertDontSee('Private Draft');
        $this->get('/admin/members?status=draft')->assertSessionHasErrors('status');
        $this->get("/admin/members/{$draft->id}")->assertNotFound();
        $this->get("/admin/members/{$draft->id}/edit")->assertRedirect(route('admin.members.index'));
        $this->put("/admin/members/{$draft->id}", $this->profile(['full_name' => 'Changed Draft']))->assertSessionHas('error');
        $this->assertSame('Private Draft', $draft->fresh()->full_name);
    }

    public function test_verification_officers_see_only_assigned_members(): void
    {
        $mine = $this->rename($this->submittedMember(), 'Assigned Person');
        $other = $this->rename($this->submittedMember(), 'Unassigned Person');
        app(VerificationService::class)->assign($mine, $this->officer, $this->admin);

        $this->asAdmin($this->officer)->get('/admin/members')->assertOk()->assertSee('Assigned Person')->assertDontSee('Unassigned Person');
        $this->get('/admin/members?q=Person')->assertOk()->assertDontSee('Unassigned Person');
        $this->get("/admin/members/{$mine->id}")->assertOk();
        $this->get("/admin/members/{$other->id}")->assertForbidden();

        $mine->refresh();
        $this->asAdmin($this->admin);
        app(\App\Services\Admin\AssignmentService::class)->revoke(\App\Models\AdminAssignment::query()->sole(), $this->admin);
        $this->asAdmin($this->officer)->get('/admin/members')->assertOk()->assertDontSee('Assigned Person');
        $this->get("/admin/members/{$mine->id}")->assertForbidden();
    }

    public function test_searching_needs_its_own_permission(): void
    {
        $mine = $this->rename($this->submittedMember(), 'Assigned Person');
        app(VerificationService::class)->assign($mine, $this->officer, $this->admin);
        $role = Role::query()->where('slug', Role::VERIFICATION_OFFICER)->sole();
        $role->permissions()->detach(Permission::query()->where('slug', 'members.search')->pluck('id'));

        $this->asAdmin($this->officer->fresh())->get('/admin/members')->assertOk()->assertSee('Assigned Person')->assertDontSee('name="q"', false);
        $this->get('/admin/members?q=Assigned')->assertForbidden();
    }

    public function test_members_and_election_officers_have_no_access(): void
    {
        $member = $this->approvedMember($this->admin);

        foreach (['', "/{$member->id}", "/{$member->id}/edit"] as $path) {
            $this->asAdmin($this->electionOfficer())->get('/admin/members'.$path)->assertForbidden();
            $this->asMember($member)->get('/admin/members'.$path)->assertRedirect(route('admin.login'));
        }
        $this->asAdmin($this->electionOfficer())->post("/admin/members/{$member->id}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->assertSame(MembershipStatus::Approved, $member->fresh()->status);
    }

    // ---- Profile -----------------------------------------------------------

    public function test_profile_shows_the_record_and_its_history(): void
    {
        $member = $this->approvedMember($this->admin);

        $this->asAdmin($this->admin)->get("/admin/members/{$member->id}")->assertOk()
            ->assertSee('Asha Kumari Verma')->assertSee('Ramesh Verma')->assertSee('15-07-1985')
            ->assertSee('Government Higher Secondary School')->assertSee('462001')
            ->assertSee($member->membership_id)->assertSee($member->registration_reference)
            ->assertSee(__('members.period_status.active'))
            ->assertSee(MembershipStatus::PendingVerification->label())
            ->assertSee(__('verification.by', ['name' => 'Chief Admin']))
            ->assertSee(__('members.payments'));

        $this->admin->forceFill(['locale' => 'hi'])->save();
        foreach (['/admin/members', "/admin/members/{$member->id}", "/admin/members/{$member->id}/edit", '/admin/members/exports', '/admin/members/import'] as $path) {
            $this->asAdmin($this->admin->fresh())->get($path)->assertOk()->assertSee(__('admin.menu.members', [], 'hi'))->assertDontSee('members.');
        }
    }

    public function test_payment_history_needs_the_payments_permission(): void
    {
        $member = $this->submittedMember();
        app(VerificationService::class)->assign($member, $this->officer, $this->admin);

        $this->asAdmin($this->officer)->get("/admin/members/{$member->id}")->assertOk()->assertDontSee(__('members.payments'));
    }

    // ---- Suspend / reactivate ------------------------------------------------

    public function test_suspend_and_reactivate(): void
    {
        $member = $this->approvedMember($this->admin);
        $token = CardService::current($member)->verification_token;

        $this->asAdmin($this->admin)->from("/admin/members/{$member->id}")->post("/admin/members/{$member->id}/suspend", [])->assertSessionHasErrors('reason');
        $this->post("/admin/members/{$member->id}/suspend", ['reason' => '   '])->assertSessionHasErrors('reason');
        $this->assertSame(MembershipStatus::Approved, $member->fresh()->status);

        $this->post("/admin/members/{$member->id}/suspend", ['reason' => 'Disciplinary decision 4/2026'])
            ->assertRedirect(route('admin.members.show', $member))->assertSessionHas('status', __('members.suspended'));
        $this->assertSame(MembershipStatus::Suspended, $member->fresh()->status);

        $history = MembershipStatusHistory::query()->where('member_id', $member->id)->latest('id')->first();
        $this->assertSame(MembershipStatus::Suspended, $history->to_status);
        $this->assertSame('Disciplinary decision 4/2026', $history->reason);
        $this->assertSame($this->admin->id, $history->changed_by_user_id);

        $log = AdminActivityLog::query()->where('action', 'member.suspended')->sole();
        $this->assertSame($member->id, $log->subject_id);
        $this->assertSame('Disciplinary decision 4/2026', $log->reason);
        $this->assertEquals(['status' => 'approved'], $log->old_value);

        // The same card stops verifying and the member's card page closes.
        $this->get("/verify/{$token}")->assertOk()->assertSee(__('cards.verify.not_valid'));

        $this->asAdmin($this->admin)->post("/admin/members/{$member->id}/reactivate", ['reason' => 'Appeal accepted'])->assertSessionHas('status', __('members.reactivated'));
        $this->assertSame(MembershipStatus::Approved, $member->fresh()->status);
        $this->assertSame('Appeal accepted', AdminActivityLog::query()->where('action', 'member.reactivated')->sole()->reason);
        $this->get("/verify/{$token}")->assertOk()->assertDontSee(__('cards.verify.not_valid'));
    }

    public function test_only_possible_from_the_right_status(): void
    {
        $submitted = $this->submittedMember();
        $approved = $this->approvedMember($this->admin);

        $this->asAdmin($this->admin);
        $this->post("/admin/members/{$submitted->id}/suspend", ['reason' => 'x'])->assertSessionHas('error', __('members.errors.wrong_status'));
        $this->post("/admin/members/{$submitted->id}/reactivate")->assertSessionHas('error', __('members.errors.wrong_status'));
        $this->post("/admin/members/{$approved->id}/reactivate")->assertSessionHas('error', __('members.errors.wrong_status'));

        $this->post("/admin/members/{$approved->id}/suspend", ['reason' => 'x']);
        $this->post("/admin/members/{$approved->id}/suspend", ['reason' => 'again'])->assertSessionHas('error', __('members.errors.wrong_status'));

        $this->assertSame(MembershipStatus::Submitted, $submitted->fresh()->status);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'member.suspended')->count());

        // Reactivating is not a way around expiry or rejection.
        foreach ([MembershipStatus::Expired, MembershipStatus::Rejected] as $status) {
            $approved->fresh()->forceFill(['status' => $status])->save();
            $this->post("/admin/members/{$approved->id}/reactivate")->assertSessionHas('error', __('members.errors.wrong_status'));
            $this->assertSame($status, $approved->fresh()->status);
        }
    }

    public function test_suspending_needs_its_own_permission_and_scope(): void
    {
        $mine = $this->approvedMember($this->admin);
        $other = $this->approvedMember($this->admin);
        (new \App\Models\AdminAssignment)->forceFill([
            'user_id' => $this->officer->id, 'assignment_type' => \App\Models\AdminAssignment::TYPE_MEMBER_VERIFICATION,
            'subject_type' => $mine->getMorphClass(), 'subject_id' => $mine->id, 'assigned_by_user_id' => $this->admin->id, 'assigned_at' => now(),
        ])->save();

        // Assigned, but without the permission.
        $this->asAdmin($this->officer)->post("/admin/members/{$mine->id}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->get("/admin/members/{$mine->id}")->assertOk()->assertDontSee(__('members.suspend'))->assertDontSee(__('members.correct'));
        $this->put("/admin/members/{$mine->id}", $this->profile())->assertForbidden();

        // With the permission, but only for assigned members.
        $this->grantOfficers(['members.suspend', 'members.reactivate', 'members.edit']);
        $this->asAdmin($this->officer)->post("/admin/members/{$other->id}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->put("/admin/members/{$other->id}", $this->profile())->assertForbidden();
        $this->assertSame(MembershipStatus::Approved, $other->fresh()->status);

        $this->post("/admin/members/{$mine->id}/suspend", ['reason' => 'Assigned case'])->assertSessionHas('status', __('members.suspended'));
        $this->assertSame(MembershipStatus::Suspended, $mine->fresh()->status);
    }

    // ---- Profile correction ---------------------------------------------------

    public function test_correction_is_saved_and_audited_with_old_and_new_values(): void
    {
        $member = $this->approvedMember($this->admin);
        $other = \App\Models\MasterOption::factory()->create(['type' => 'profession', 'code' => 'second', 'name_en' => 'Second profession', 'name_hi' => 'दूसरा व्यवसाय']);

        $this->asAdmin($this->admin)->get("/admin/members/{$member->id}/edit")->assertOk()->assertSee('Asha Kumari Verma');
        $this->put("/admin/members/{$member->id}", $this->profile([
            'full_name' => 'Asha Verma', 'profession_option_id' => $other->id, 'pin_code' => '110001',
        ]))->assertRedirect(route('admin.members.show', $member))->assertSessionHas('status', __('members.corrected'));

        $member->refresh();
        $this->assertSame('Asha Verma', $member->full_name);
        $this->assertSame('110001', $member->address->pin_code);
        $this->assertSame(MembershipStatus::Approved, $member->status, 'A correction changes no status (BD-07).');

        $log = AdminActivityLog::query()->where('action', 'member.profile_corrected')->sole();
        $this->assertSame('Member sent a corrected certificate', $log->reason);
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertEquals(['full_name' => 'Asha Kumari Verma', 'profession_option_id' => 'Test profession', 'pin_code' => '462001', 'address' => "House 12, Test Colony\nTest City"], $log->old_value);
        $this->assertEquals(['full_name' => 'Asha Verma', 'profession_option_id' => 'Second profession', 'pin_code' => '110001', 'address' => 'House 12, Test Colony'], $log->new_value);
    }

    public function test_correction_needs_a_reason_and_cannot_empty_or_break_fields(): void
    {
        $member = $this->approvedMember($this->admin);
        $url = "/admin/members/{$member->id}";
        $this->asAdmin($this->admin);

        $this->put($url, ['reason' => ''] + $this->profile(['full_name' => 'New Name']))->assertSessionHasErrors('reason');
        foreach (['full_name', 'father_or_husband_name', 'date_of_birth', 'gender_option_id', 'address', 'pin_code', 'education_qualification_option_id',
            'profession_option_id', 'institution_name', 'designation_option_id', 'experience_years'] as $field) {
            $this->put($url, $this->profile([$field => '']))->assertSessionHasErrors($field);
        }

        $this->put($url, $this->profile(['full_name' => '=HYPERLINK("x")']))->assertSessionHasErrors('full_name');
        $this->put($url, $this->profile(['date_of_birth' => now()->addDay()->format('Y-m-d')]))->assertSessionHasErrors('date_of_birth');
        $this->put($url, $this->profile(['gender_option_id' => $this->options['profession']->id]))->assertSessionHasErrors('gender_option_id');
        $this->put($url, $this->profile(['designation_option_id' => $this->options['designation_other']->id, 'designation_other' => '']))->assertSessionHasErrors('designation_other');

        $this->assertSame('Asha Kumari Verma', $member->fresh()->full_name);
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'member.profile_corrected')->count());
    }

    public function test_correction_cannot_touch_identity_status_or_numbers(): void
    {
        $member = $this->approvedMember($this->admin);
        $before = $member->only(['user_id', 'status', 'membership_id', 'registration_reference', 'membership_plan_id']);
        $user = $member->user->only(['mobile', 'email', 'role_id', 'password']);

        $this->asAdmin($this->admin)->put("/admin/members/{$member->id}", $this->profile(['full_name' => 'Only This Changes']) + [
            'mobile' => '+919999999999', 'email' => 'attacker@example.test', 'status' => 'rejected', 'membership_id' => 'MEM-999999',
            'registration_reference' => 'REG-X', 'user_id' => $this->admin->id, 'membership_plan_id' => 999, 'role_id' => $this->admin->role_id,
        ])->assertSessionHas('status', __('members.corrected'));

        $this->assertEquals($before, $member->fresh()->only(array_keys($before)));
        $this->assertEquals($user, $member->user->fresh()->only(array_keys($user)));
    }

    public function test_nothing_is_audited_when_nothing_changes(): void
    {
        $member = $this->approvedMember($this->admin);

        $this->asAdmin($this->admin)->put("/admin/members/{$member->id}", $this->personalData() + ['reason' => 'No change'])
            ->assertSessionHas('status', __('members.unchanged'));
        $this->assertSame(0, AdminActivityLog::query()->where('action', 'member.profile_corrected')->count());
    }

    public function test_rejected_records_cannot_be_corrected(): void
    {
        $member = $this->submittedMember();
        $member->forceFill(['status' => MembershipStatus::Rejected])->save();

        $this->asAdmin($this->admin)->put("/admin/members/{$member->id}", $this->profile(['full_name' => 'Changed']))->assertSessionHas('error', __('members.errors.not_correctable'));
        $this->assertSame('Asha Kumari Verma', $member->fresh()->full_name);
    }

    public function test_members_cannot_edit_themselves_until_fields_are_decided(): void
    {
        $member = $this->approvedMember($this->admin);
        $service = app(MemberManagementService::class);

        $this->assertSame([], MemberManagementService::selfEditableFields());
        try {
            $service->correctOwn($member, ['institution_name' => 'New School'], $member->user);
            $this->fail('Self-editing must be off.');
        } catch (AdminActionDenied $e) {
            $this->assertSame('members.errors.self_edit_off', $e->messageKey);
        }

        // Even when configured, names outside the fixed pool never count.
        config(['eams.membership.self_editable_fields' => ['institution_name', 'full_name', 'status', 'user_id']]);
        $this->assertSame(['institution_name'], MemberManagementService::selfEditableFields());
        $changed = $service->correctOwn($member, ['institution_name' => 'New School', 'full_name' => 'Changed', 'status' => 'rejected'], $member->user);
        $this->assertSame(['institution_name'], $changed);
        $this->assertSame('Asha Kumari Verma', $member->fresh()->full_name);
        $this->assertSame('New School', $member->fresh()->institution_name);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'member.profile_self_edited')->count());

        $this->expectExceptionObject(new AdminActionDenied('members.errors.not_yours'));
        $service->correctOwn($member, ['institution_name' => 'Stolen'], $this->applicant());
    }

    public function test_an_application_is_still_saved_the_same_way(): void
    {
        $user = $this->applicant();
        $service = app(MembershipApplicationService::class);
        $member = $service->start($user);
        $service->savePersonal($member, $this->personalData(['designation_other' => 'Ignored text']));
        $this->assertNull($member->fresh()->designation_other, 'C-24: free text only with the designation "other".');

        $service->savePersonal($member, $this->personalData(['designation_option_id' => $this->options['designation_other']->id, 'designation_other' => 'Librarian']));
        $this->assertSame('Librarian', $member->fresh()->designation_other);
        $this->assertSame('462001', $member->fresh()->address->pin_code);
    }
}
