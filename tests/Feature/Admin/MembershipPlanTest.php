<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivityLog;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\ReferenceData\MembershipPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 5: plan CRUD, zero-fee plan, fee snapshot, audit log.
 * No plan, fee or validity is preset (BD-03, C-12, BD-10).
 */
class MembershipPlanTest extends TestCase
{
    use CreatesAdmins, RefreshDatabase;

    private User $admin;

    private const VALID = [
        'code' => 'annual_test',
        'name_en' => 'Annual (test)',
        'name_hi' => 'वार्षिक (परीक्षण)',
        'description_en' => 'Test description',
        'description_hi' => '',
        'registration_fee' => '500',
        'renewal_fee' => '250.5',
        'validity_months' => '12',
        'sort_order' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->admin = $this->superAdmin();
    }

    public function test_no_plan_exists_until_an_administrator_creates_one(): void
    {
        config(['eams.super_admin' => ['name' => null, 'email' => null, 'mobile' => null, 'password' => null]]);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertSame(0, MembershipPlan::query()->count());
        $this->actingAs($this->admin, 'admin')->get('/admin/plans')->assertOk()->assertSee(__('admin.plans.empty'));
    }

    public function test_super_admin_creates_a_plan_exactly_as_entered(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/plans', self::VALID)
            ->assertRedirect(route('admin.plans.index'))
            ->assertSessionHas('status', __('admin.plans.created'));

        $plan = MembershipPlan::query()->sole();
        $this->assertSame('annual_test', $plan->code);
        $this->assertSame('500.00', $plan->registration_fee);
        $this->assertSame('250.50', $plan->renewal_fee);
        $this->assertSame('INR', $plan->currency);
        $this->assertSame(12, $plan->validity_months);
        $this->assertNull($plan->description_hi);
        $this->assertTrue($plan->is_active);

        $log = AdminActivityLog::query()->where('action', 'plan.created')->sole();
        $this->assertSame('plans', $log->module);
        $this->assertSame('500.00', $log->new_value['registration_fee']);
        $this->assertSame('annual_test', $log->new_value['plan_code']); // readable, not redacted

        $this->get('/admin/plans')->assertOk()->assertSee('Annual (test)')->assertSee('₹500.00')->assertSee('₹250.50');
    }

    public function test_validity_may_be_left_undefined(): void
    {
        $this->actingAs($this->admin, 'admin')->post('/admin/plans', ['validity_months' => ''] + self::VALID)->assertSessionHasNoErrors();

        $this->assertNull(MembershipPlan::query()->sole()->validity_months);
        $this->get('/admin/plans')->assertSee(__('admin.plans.validity_none'));
    }

    public function test_zero_fee_plan_needs_no_payment(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post('/admin/plans', ['code' => 'free_test', 'registration_fee' => '0', 'renewal_fee' => '0.00'] + self::VALID)
            ->assertSessionHasNoErrors();

        $plan = MembershipPlan::query()->sole();
        $this->assertSame('0.00', $plan->registration_fee);
        $this->assertFalse($plan->requiresPayment(MembershipPlan::PURPOSE_REGISTRATION));
        $this->assertFalse($plan->requiresPayment(MembershipPlan::PURPOSE_RENEWAL));
        $this->get('/admin/plans')->assertSee(__('admin.plans.no_fee'));

        $paid = MembershipPlan::factory()->create(['registration_fee' => '0.01', 'renewal_fee' => '0']);
        $this->assertTrue($paid->requiresPayment(MembershipPlan::PURPOSE_REGISTRATION));
        $this->assertFalse($paid->requiresPayment(MembershipPlan::PURPOSE_RENEWAL));
    }

    public function test_fees_and_fields_are_validated(): void
    {
        $this->actingAs($this->admin, 'admin');

        foreach (['-1', '1.234', '1e3', '1,000', '', 'abc', '10000000000'] as $bad) {
            $this->post('/admin/plans', ['registration_fee' => $bad] + self::VALID)->assertSessionHasErrors('registration_fee');
        }
        $this->post('/admin/plans', ['renewal_fee' => '-5'] + self::VALID)->assertSessionHasErrors('renewal_fee');
        $this->post('/admin/plans', ['validity_months' => '0'] + self::VALID)->assertSessionHasErrors('validity_months');
        $this->post('/admin/plans', ['name_hi' => ''] + self::VALID)->assertSessionHasErrors('name_hi');
        $this->post('/admin/plans', ['code' => 'Bad Code'] + self::VALID)->assertSessionHasErrors('code');

        $this->assertSame(0, MembershipPlan::query()->count());
    }

    public function test_codes_are_unique_including_deleted_plans_and_fixed_after_creation(): void
    {
        MembershipPlan::factory()->create(['code' => 'old_plan'])->delete();

        $this->actingAs($this->admin, 'admin')
            ->post('/admin/plans', ['code' => 'old_plan'] + self::VALID)
            ->assertSessionHasErrors('code');

        $plan = MembershipPlan::factory()->create(['code' => 'kept_code']);
        $this->put("/admin/plans/{$plan->id}", ['code' => 'new_code'] + self::VALID)->assertSessionHasNoErrors();
        $this->assertSame('kept_code', $plan->fresh()->code);
    }

    public function test_editing_a_plan_is_audited_with_old_and_new_values(): void
    {
        $plan = MembershipPlan::factory()->create(['registration_fee' => '100.00', 'renewal_fee' => '50.00', 'name_en' => 'Old name']);

        $this->actingAs($this->admin, 'admin')
            ->put("/admin/plans/{$plan->id}", ['registration_fee' => '150', 'renewal_fee' => '50'] + self::VALID)
            ->assertSessionHas('status', __('admin.plans.updated'));

        $log = AdminActivityLog::query()->where('action', 'plan.updated')->sole();
        $this->assertSame('100.00', $log->old_value['registration_fee']);
        $this->assertSame('150.00', $log->new_value['registration_fee']);
        $this->assertSame('Old name', $log->old_value['name_en']);
        $this->assertArrayNotHasKey('renewal_fee', $log->new_value); // unchanged values are not repeated

        // Saving again with no change writes no entry.
        $this->put("/admin/plans/{$plan->id}", ['registration_fee' => '150', 'renewal_fee' => '50'] + self::VALID);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'plan.updated')->count());
    }

    public function test_fee_snapshot_is_not_changed_by_later_plan_edits(): void
    {
        $plan = MembershipPlan::factory()->create([
            'code' => 'snap_test', 'name_en' => 'Snapshot plan', 'name_hi' => 'स्नैपशॉट योजना',
            'registration_fee' => '300.00', 'renewal_fee' => '200.00', 'validity_months' => 24,
        ]);
        $member = Member::factory()->create(['membership_plan_id' => $plan->id]);

        $membership = (new MemberMembership)->forceFill($plan->snapshot() + [
            'member_id' => $member->id,
            'period_type' => 'initial',
            'starts_on' => now()->toDateString(),
            'status' => 'active',
        ]);
        $membership->save();

        app(MembershipPlanService::class)->update($plan, [
            'name_en' => 'Renamed plan', 'name_hi' => 'नया नाम', 'registration_fee' => '999', 'renewal_fee' => '888',
            'validity_months' => 6, 'sort_order' => 0,
        ], $this->admin);

        $membership->refresh();
        $this->assertSame('snap_test', $membership->plan_code);
        $this->assertSame('Snapshot plan', $membership->plan_name_en);
        $this->assertSame('300.00', $membership->registration_fee);
        $this->assertSame('200.00', $membership->renewal_fee);
        $this->assertSame(24, $membership->validity_months);
        $this->assertSame('999.00', $plan->fresh()->registration_fee);
        $this->assertSame('999.00', $plan->fresh()->feeFor(MembershipPlan::PURPOSE_REGISTRATION));
    }

    public function test_plans_in_use_cannot_be_deleted_but_can_be_deactivated(): void
    {
        $used = MembershipPlan::factory()->create();
        $unused = MembershipPlan::factory()->create();
        Member::factory()->create(['membership_plan_id' => $used->id]);

        $this->actingAs($this->admin, 'admin');
        $this->delete("/admin/plans/{$used->id}")->assertSessionHas('error', __('admin.plans.errors.in_use'));
        $this->delete("/admin/plans/{$unused->id}")->assertSessionHas('status', __('admin.plans.deleted'));
        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($unused);

        $this->post("/admin/plans/{$used->id}/status", ['active' => '0'])->assertSessionHas('status', __('admin.plans.deactivated'));
        $this->assertFalse($used->fresh()->is_active);
        $this->assertSame([], MembershipPlan::query()->selectable()->pluck('id')->all());
        $this->assertSame($used->id, Member::query()->sole()->membershipPlan->id);

        $this->assertSame(['plan.deleted', 'plan.deactivated'], AdminActivityLog::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_officers_cannot_manage_plans(): void
    {
        $plan = MembershipPlan::factory()->create();

        foreach ([$this->electionOfficer(), $this->verificationOfficer()] as $officer) {
            $this->actingAs($officer, 'admin');
            $this->get('/admin/plans')->assertForbidden();
            $this->post('/admin/plans', self::VALID)->assertForbidden();
            $this->put("/admin/plans/{$plan->id}", self::VALID)->assertForbidden();
            $this->delete("/admin/plans/{$plan->id}")->assertForbidden();
        }

        $this->assertSame(1, MembershipPlan::query()->count());
    }

    public function test_screens_render_in_hindi(): void
    {
        $plan = MembershipPlan::factory()->create(['name_hi' => 'आजीवन (परीक्षण)']);
        $this->admin->forceFill(['locale' => 'hi'])->save();

        $this->actingAs($this->admin, 'admin');
        $this->get('/admin/plans')->assertOk()->assertSee('आजीवन (परीक्षण)')->assertSee(__('admin.plans.title', [], 'hi'));
        $this->get('/admin/plans/create')->assertOk();
        $this->get("/admin/plans/{$plan->id}/edit")->assertOk();
    }
}
