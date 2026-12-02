<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Membership\ApplicationDenied;
use App\Services\Membership\MembershipApplicationService;
use App\Support\RegistrationReference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 6: registration with all 15 fields, draft save and resume,
 * zero-fee submission, paid plan blocked until payment, unique Registration
 * Reference, duplicate registration blocked.
 */
class ApplicationFlowTest extends TestCase
{
    use BuildsApplications, CreatesAdmins, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seedRbac();
        $this->createMasterOptions();
        $this->user = $this->applicant();
    }

    private function paymentFor(Member $member, PaymentStatus $status): PaymentTransaction
    {
        $payment = (new PaymentTransaction)->forceFill([
            'reference' => 'TEST-'.Str::upper(Str::random(12)),
            'payable_type' => $member->getMorphClass(),
            'payable_id' => $member->id,
            'purpose' => PaymentTransaction::PURPOSE_REGISTRATION_FEE,
            'user_id' => $member->user_id,
            'amount' => $member->membershipPlan->feeFor(MembershipPlan::PURPOSE_REGISTRATION),
            'currency' => 'INR',
            'status' => $status,
            'gateway' => 'test',
            'metadata' => ['membership_plan_id' => $member->membership_plan_id], // as every real order carries
        ]);
        $payment->save();

        return $payment;
    }

    public function test_registration_with_all_fifteen_fields_through_the_screens(): void
    {
        $plan = MembershipPlan::factory()->free()->create(['name_en' => 'Test free plan']);
        $this->actingAs($this->user, 'web');

        $this->get('/member/application')->assertOk()->assertSee(__('membership.application.not_started'));
        $this->post('/member/application')->assertRedirect(route('member.application.personal'));

        $this->get('/member/application/personal')->assertOk()
            ->assertSee($this->user->mobile)->assertSee($this->user->email); // fields 5 and 6 from the account
        $this->put('/member/application/personal', $this->personalData() + ['next' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('member.application.documents'));

        $this->get('/member/application/documents')->assertOk();
        $this->post('/member/application/documents/profile_photo', ['document' => $this->photo()])->assertSessionHasNoErrors();
        $this->post('/member/application/documents/identity_proof', ['document' => $this->identityPdf()])->assertSessionHasNoErrors();

        $this->get('/member/application/plan')->assertOk()->assertSee('Test free plan');
        $this->put('/member/application/plan', ['membership_plan_id' => $plan->id])->assertRedirect(route('member.application.review'));

        $this->get('/member/application/review')->assertOk()
            ->assertSee('Asha Kumari Verma')->assertSee('Ramesh Verma')->assertSee('15-07-1985')
            ->assertSee('Test gender')->assertSee('462001')->assertSee('Test qualification')->assertSee('Test profession')
            ->assertSee('Government Higher Secondary School')->assertSee('Test designation')
            ->assertSee(__('membership.application.payment.not_required'));

        $this->post('/member/application/submit')->assertRedirect(route('member.application.show'));

        $member = Member::query()->sole();
        $this->assertSame(MembershipStatus::Submitted, $member->status);
        $this->assertMatchesRegularExpression(RegistrationReference::pattern(), $member->registration_reference);
        $this->assertNotNull($member->submitted_at);
        $this->assertSame('Asha Kumari Verma', $member->full_name);
        $this->assertSame('1985-07-15', $member->date_of_birth->format('Y-m-d'));
        $this->assertSame(12, $member->experience_years);
        $this->assertSame("House 12, Test Colony\nTest City", $member->address->address);
        $this->assertSame('462001', $member->address->pin_code);
        $this->assertNotNull($member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO));
        $this->assertNotNull($member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF));
        $this->assertSame($plan->id, $member->membership_plan_id);

        $this->get('/member/application')->assertSee($member->registration_reference)->assertSee(MembershipStatus::Submitted->label());
        $this->get('/member')->assertSee($member->registration_reference);
    }

    public function test_every_status_change_is_recorded(): void
    {
        $member = $this->completeDraft($this->user, MembershipPlan::factory()->free()->create());
        app(MembershipApplicationService::class)->submit($member, $this->user);

        $history = MembershipStatusHistory::query()->where('member_id', $member->id)->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertNull($history[0]->from_status);
        $this->assertSame(MembershipStatus::Draft, $history[0]->to_status);
        $this->assertSame(MembershipStatus::Draft, $history[1]->from_status);
        $this->assertSame(MembershipStatus::Submitted, $history[1]->to_status);
        $this->assertSame($this->user->id, $history[1]->changed_by_user_id);
        $this->assertSame($member->fresh()->registration_reference, $history[1]->metadata['registration_reference']);
    }

    public function test_draft_is_saved_incomplete_and_resumed_later(): void
    {
        $this->actingAs($this->user, 'web')->post('/member/application');

        $this->put('/member/application/personal', ['full_name' => 'Partial Applicant', 'pin_code' => '462001', 'next' => '0'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('member.application.personal'));

        $member = Member::query()->sole();
        $this->assertSame(MembershipStatus::Draft, $member->status);
        $this->assertSame('Partial Applicant', $member->full_name);
        $this->assertNull($member->father_or_husband_name);

        // Later: a new session picks up where it stopped.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user->fresh(), 'web');
        $this->get('/member/application')->assertOk()->assertSee(__('membership.application.continue'))
            ->assertSee(__('membership.checklist.missing.father_or_husband_name'));
        $this->get('/member/application/personal')->assertOk()->assertSee('Partial Applicant')->assertSee('462001');

        $this->put('/member/application/personal', $this->personalData(['full_name' => 'Partial Applicant']))->assertSessionHasNoErrors();
        $this->assertSame('Ramesh Verma', $member->fresh()->father_or_husband_name);
        $this->assertSame(1, Member::query()->count());
    }

    public function test_incomplete_application_cannot_be_submitted(): void
    {
        $this->actingAs($this->user, 'web')->post('/member/application');
        $this->put('/member/application/personal', ['full_name' => 'Only Name']);

        $this->post('/member/application/submit')
            ->assertRedirect(route('member.application.review'))
            ->assertSessionHas('error', __('membership.application.errors.incomplete'));

        $blockers = session('blockers');
        $this->assertContains('membership.checklist.missing.date_of_birth', $blockers);
        $this->assertContains('membership.checklist.missing.identity_proof', $blockers);
        $this->assertContains('membership.checklist.plan_missing', $blockers);
        $this->assertSame(MembershipStatus::Draft, Member::query()->sole()->status);
    }

    public function test_required_fields_are_configurable(): void
    {
        config(['eams.registration.required_fields' => array_values(array_diff(config('eams.registration.required_fields'), ['institution_name']))]);
        $member = $this->completeDraft($this->user, MembershipPlan::factory()->free()->create());
        $member->forceFill(['institution_name' => null])->save();

        app(MembershipApplicationService::class)->submit($member, $this->user);
        $this->assertSame(MembershipStatus::Submitted, $member->fresh()->status);
    }

    public function test_zero_fee_plan_is_submitted_without_payment(): void
    {
        $member = $this->completeDraft($this->user, MembershipPlan::factory()->free()->create());

        $this->actingAs($this->user, 'web')->post('/member/application/submit')->assertSessionHas('status');

        $this->assertSame(MembershipStatus::Submitted, $member->fresh()->status);
        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_paid_plan_is_blocked_until_payment_is_confirmed(): void
    {
        $member = $this->completeDraft($this->user, MembershipPlan::factory()->create(['registration_fee' => '500.00']));
        $this->actingAs($this->user, 'web');

        $this->get('/member/application/review')->assertSee(__('membership.application.payment.required'));
        $this->post('/member/application/submit')->assertSessionHas('error');
        $this->assertContains('membership.checklist.payment_required', session('blockers'));

        $payment = $this->paymentFor($member, PaymentStatus::Pending);
        $this->post('/member/application/submit');
        $this->assertContains('membership.checklist.payment_pending', session('blockers'));

        $payment->forceFill(['status' => PaymentStatus::Failed])->save();
        $this->post('/member/application/submit');
        $this->assertContains('membership.checklist.payment_required', session('blockers'));
        $this->assertSame(MembershipStatus::Draft, $member->fresh()->status);

        $this->paymentFor($member, PaymentStatus::Paid);
        $this->post('/member/application/submit')->assertSessionHas('status');
        $this->assertSame(MembershipStatus::Submitted, $member->fresh()->status);
    }

    public function test_plan_cannot_change_once_a_payment_is_open(): void
    {
        $paid = MembershipPlan::factory()->create(['registration_fee' => '500.00']);
        $other = MembershipPlan::factory()->create();
        $member = $this->completeDraft($this->user, $paid);
        $this->paymentFor($member, PaymentStatus::Created);

        $this->actingAs($this->user, 'web')
            ->put('/member/application/plan', ['membership_plan_id' => $other->id])
            ->assertSessionHas('error', __('membership.application.errors.plan_locked'));
        $this->assertSame($paid->id, $member->fresh()->membership_plan_id);
    }

    public function test_only_active_plans_can_be_chosen_and_a_deactivated_plan_blocks_submission(): void
    {
        $inactive = MembershipPlan::factory()->create(['is_active' => false]);
        $plan = MembershipPlan::factory()->free()->create();
        $member = $this->completeDraft($this->user, $plan);

        $this->actingAs($this->user, 'web')->put('/member/application/plan', ['membership_plan_id' => $inactive->id])
            ->assertSessionHasErrors('membership_plan_id');

        $plan->forceFill(['is_active' => false])->save();
        $this->post('/member/application/submit');
        $this->assertContains('membership.checklist.plan_inactive', session('blockers'));
        $this->assertSame(MembershipStatus::Draft, $member->fresh()->status);
    }

    public function test_registration_references_are_unique(): void
    {
        $plan = MembershipPlan::factory()->free()->create();
        $references = [];
        foreach (range(1, 5) as $i) {
            $user = $this->applicant();
            $member = $this->completeDraft($user, $plan);
            $references[] = app(MembershipApplicationService::class)->submit($member, $user)->registration_reference;
        }
        $this->assertCount(5, array_unique($references));

        // The database refuses a duplicate even if one were generated twice.
        $this->expectException(UniqueConstraintViolationException::class);
        Member::factory()->create()->forceFill(['registration_reference' => $references[0]])->save();
    }

    public function test_one_application_per_account_and_no_changes_after_submission(): void
    {
        $service = app(MembershipApplicationService::class);
        $first = $service->start($this->user);
        $this->assertTrue($first->is($service->start($this->user)));

        $this->actingAs($this->user, 'web')->post('/member/application');
        $this->assertSame(1, Member::query()->where('user_id', $this->user->id)->count());

        $member = $this->completeDraft($this->user, MembershipPlan::factory()->free()->create());
        $service->submit($member, $this->user);
        $reference = $member->fresh()->registration_reference;

        $this->put('/member/application/personal', $this->personalData(['full_name' => 'Changed Name']))
            ->assertRedirect(route('member.application.show'))->assertSessionHas('error', __('membership.application.errors.not_editable'));
        $this->post('/member/application/documents/profile_photo', ['document' => $this->photo()])
            ->assertRedirect(route('member.application.show'));
        $this->post('/member/application/submit')->assertSessionHas('error', __('membership.application.errors.not_editable'));
        $this->get('/member/application/review')->assertRedirect(route('member.application.show'));

        $member->refresh();
        $this->assertSame('Asha Kumari Verma', $member->full_name);
        $this->assertSame($reference, $member->registration_reference);
        $this->assertSame(1, MembershipStatusHistory::query()->where('to_status', MembershipStatus::Submitted)->count());
    }

    public function test_administrator_accounts_cannot_apply(): void
    {
        $admin = $this->superAdmin();

        try {
            app(MembershipApplicationService::class)->start($admin);
            $this->fail('An administrator must not be able to apply.');
        } catch (ApplicationDenied $e) {
            $this->assertSame('membership.application.errors.admin_account', $e->messageKey);
        }

        $this->actingAs($admin, 'web')->get('/member/application')->assertRedirect(route('login'));
        $this->assertSame(0, Member::query()->count());
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/member/application', '/member/application/personal', '/member/application/review'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
        $this->post('/member/application/submit')->assertRedirect(route('login'));
    }

    public function test_verified_mobile_can_be_required(): void
    {
        $user = $this->applicant(['mobile_verified_at' => null]);
        $member = $this->completeDraft($user, MembershipPlan::factory()->free()->create());

        config(['eams.registration.require_verified_mobile' => true]);
        $this->actingAs($user, 'web')->post('/member/application/submit');
        $this->assertContains('membership.checklist.mobile_unverified', session('blockers'));

        config(['eams.registration.require_verified_mobile' => false]);
        $this->post('/member/application/submit')->assertSessionHas('status');
        $this->assertSame(MembershipStatus::Submitted, $member->fresh()->status);
        $this->assertFalse(MembershipStatusHistory::query()->where('to_status', MembershipStatus::Submitted)->sole()->metadata['mobile_verified']);
    }

    public function test_screens_render_in_hindi(): void
    {
        $this->user->forceFill(['locale' => 'hi'])->save();
        MembershipPlan::factory()->free()->create(['name_hi' => 'निःशुल्क परीक्षण योजना']);
        $this->actingAs($this->user, 'web')->post('/member/application');

        $this->get('/member/application')->assertOk()->assertSee('सदस्यता आवेदन');
        $this->get('/member/application/personal')->assertOk()->assertSee('पिता / पति का नाम')->assertSee('परीक्षण लिंग');
        $this->get('/member/application/documents')->assertOk()->assertSee('पहचान प्रमाण');
        $this->get('/member/application/plan')->assertOk()->assertSee('निःशुल्क परीक्षण योजना');
        $this->get('/member/application/review')->assertOk()->assertSee('अपना आवेदन जाँचें');

        $this->put('/member/application/personal', ['date_of_birth' => '2999-01-01'])
            ->assertSessionHasErrors(['date_of_birth' => __('membership.application.dob_past', [], 'hi')]);
    }
}
