<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminActivityLog;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipCard;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\PaymentReceipt;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\Payments\PaymentFailed;
use App\Notifications\Payments\PaymentSucceeded;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\CardService;
use App\Services\Membership\MemberManagementService;
use App\Services\Membership\MembershipExpiryService;
use App\Services\Membership\RenewalService;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use App\Services\Payments\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ApprovesMembers;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\CreatesAdmins;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 10: renewal payment and the expiry job. The window and grace
 * values below are TEST values — the real ones are undecided (BD-05).
 */
class MembershipRenewalTest extends TestCase
{
    use ApprovesMembers, BuildsApplications, CreatesAdmins, FakesRazorpay, RefreshDatabase;

    private User $admin;

    private MembershipPlan $plan;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->seedRbac();
        $this->createMasterOptions();
        $this->fakeRazorpay();
        $this->admin = $this->superAdmin();

        $this->travelTo(CarbonImmutable::parse('2026-01-10 06:00:00', 'UTC'));
        $this->plan = MembershipPlan::factory()->create(['registration_fee' => '0.00', 'renewal_fee' => '250.00', 'validity_months' => 12]);
        $this->member = $this->approvedMember($this->admin, $this->plan); // 10 Jan 2026 – 9 Jan 2027
    }

    private function openWindow(int $before = 30, int $after = 15): void
    {
        config(['eams.membership.renewal.opens_days_before' => $before, 'eams.membership.renewal.closes_days_after' => $after]);
    }

    private function on(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' 06:00:00', 'UTC'));
        $this->member = $this->member->fresh();
    }

    private function state(): string
    {
        return app(RenewalService::class)->state($this->member->fresh());
    }

    private function order(): PaymentTransaction
    {
        return app(PaymentService::class)->startRenewalPayment($this->member->fresh(), $this->member->user);
    }

    private function capture(PaymentTransaction $tx, ?int $paise = null): void
    {
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', $paise ?? 25000)))->assertOk();
    }

    /**
     * @return list<string>
     */
    private function flags(PaymentTransaction $tx): array
    {
        return array_column($tx->fresh()->metadata['flags'] ?? [], 'reason');
    }

    // ---- Window ----------------------------------------------------------------

    public function test_renewal_is_closed_until_both_limits_are_configured(): void
    {
        $this->on('2027-01-05');
        $this->assertNull(config('eams.membership.renewal.opens_days_before'));

        foreach ([[null, null], [30, null], [null, 15], [-1, 15], ['30', 15]] as [$before, $after]) {
            config(['eams.membership.renewal.opens_days_before' => $before, 'eams.membership.renewal.closes_days_after' => $after]);
            $this->assertSame(RenewalService::CLOSED, $this->state());
        }

        $this->asMember($this->member)->get('/member/renewal')->assertOk()->assertSee(__('members.renewal.states.closed'))->assertDontSee('action="'.route('member.renewal.store').'"', false);
        $this->post('/member/renewal')->assertRedirect(route('member.renewal.show'))->assertSessionHas('error', __('members.renewal.errors.not_open'));
        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_window_limits_are_exact_days_in_india(): void
    {
        $this->openWindow(30, 15);
        foreach ([
            '2026-12-09' => RenewalService::TOO_EARLY, '2026-12-10' => RenewalService::OPEN, '2027-01-09' => RenewalService::OPEN,
            '2027-01-10' => RenewalService::OPEN, '2027-01-24' => RenewalService::OPEN, '2027-01-25' => RenewalService::TOO_LATE,
        ] as $date => $expected) {
            $this->on($date);
            $this->assertSame($expected, $this->state(), $date);
        }

        // 20:00 UTC on the 24th is already the 25th in India.
        $this->travelTo(CarbonImmutable::parse('2027-01-24 20:00:00', 'UTC'));
        $this->assertSame(RenewalService::TOO_LATE, $this->state());
    }

    public function test_other_reasons_a_renewal_is_not_possible(): void
    {
        $this->openWindow();
        $this->on('2027-01-05');

        $this->plan->forceFill(['is_active' => false])->save();
        $this->assertSame(RenewalService::PLAN_UNAVAILABLE, $this->state());
        $this->plan->forceFill(['is_active' => true])->save();

        app(MemberManagementService::class)->suspend($this->member, 'Test', $this->admin);
        $this->assertSame(RenewalService::NOT_MEMBER, $this->state());
        $this->asMember($this->member)->post('/member/renewal')->assertSessionHas('error', __('members.renewal.errors.not_open'));

        $lifetime = $this->approvedMember($this->admin, MembershipPlan::factory()->free()->create(['validity_months' => null]));
        $this->assertSame(RenewalService::NO_EXPIRY, app(RenewalService::class)->state($lifetime));

        $applicant = $this->submittedMember();
        $this->assertSame(RenewalService::NOT_MEMBER, app(RenewalService::class)->state($applicant));
        $this->asMember($applicant)->get('/member/renewal')->assertRedirect(route('member.application.show'));
    }

    public function test_renewal_page_in_hindi(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $this->member->user->forceFill(['locale' => 'hi'])->save();

        $this->asMember($this->member->fresh())->get('/member/renewal')->assertOk()
            ->assertSee(__('members.renewal.title', [], 'hi'))->assertSee(__('members.renewal.states.open', [], 'hi'))
            ->assertSee('परीक्षण योजना')->assertDontSee('members.renewal');
    }

    // ---- Paid renewal -------------------------------------------------------------

    public function test_member_renews_before_expiry_with_a_payment(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $oldCard = CardService::current($this->member);

        $this->asMember($this->member)->get('/member/renewal')->assertOk()->assertSee('250.00')->assertSee(__('members.renewal.states.open'));
        // The browser cannot influence the amount, plan or period.
        $this->post('/member/renewal', ['amount' => '1', 'membership_plan_id' => 999, 'payable_id' => 999])->assertRedirect();

        $tx = PaymentTransaction::query()->sole();
        $this->assertSame('250.00', $tx->amount);
        $this->assertSame(PaymentTransaction::PURPOSE_RENEWAL_FEE, $tx->purpose);
        $this->assertSame('member_membership', $tx->payable_type);
        $this->get(route('member.payments.checkout', $tx))->assertOk()->assertSee(route('member.renewal.show'));
        $this->assertSame(1, MemberMembership::query()->where('member_id', $this->member->id)->count(), 'Nothing is renewed before the payment is confirmed.');

        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000);
        $this->post(route('member.payments.callback', $tx), [
            'razorpay_payment_id' => $payment['id'], 'razorpay_order_id' => $tx->gateway_order_id,
            'razorpay_signature' => $this->checkoutSignature($tx->gateway_order_id, $payment['id']),
        ])->assertRedirect(route('member.renewal.show'))->assertSessionHas('status', __('payments.messages.paid'));

        [$old, $new] = MemberMembership::query()->where('member_id', $this->member->id)->orderBy('id')->get()->all();
        $this->assertSame('superseded', $old->status);
        $this->assertSame('active', $new->status);
        $this->assertSame('renewal', $new->period_type);
        $this->assertSame('2027-01-10', $new->starts_on->toDateString(), 'BD-47: the day after the old last day.');
        $this->assertSame('2028-01-09', $new->expires_on->toDateString());
        $this->assertSame('250.00', $new->renewal_fee);

        $linked = MembershipPayment::query()->sole();
        $this->assertSame($tx->id, $linked->payment_transaction_id);
        $this->assertSame($new->id, $linked->member_membership_id);

        $receipt = PaymentReceipt::query()->sole();
        $this->assertSame('Asha Kumari Verma', $receipt->payer_name);
        $this->assertSame('renewal_fee', $receipt->purpose);
        Notification::assertSentTo($this->member->user, PaymentSucceeded::class);

        $newCard = CardService::current($this->member->fresh());
        $this->assertNotSame($oldCard->id, $newCard->id);
        $this->assertSame($new->id, $newCard->member_membership_id);
        $this->get('/verify/'.$oldCard->verification_token)->assertSee(__('cards.verify.card_withdrawn'));
        $this->get('/verify/'.$newCard->verification_token)->assertOk()->assertSee('09-01-2028');

        $this->assertSame(MembershipStatus::Approved, $this->member->fresh()->status);
        $this->assertSame('MEM-000001', $this->member->fresh()->membership_id, 'The membership number never changes.');
        $log = AdminActivityLog::query()->where('action', 'membership.renewed')->sole();
        $this->assertSame($tx->reference, $log->new_value['payment_reference']);

        // Not again: the new period has not even started.
        $this->assertSame(RenewalService::TOO_EARLY, $this->state());
    }

    public function test_late_renewal_of_an_expired_membership_starts_today_and_restores_the_status(): void
    {
        $this->openWindow(30, 60);
        config(['eams.membership.expiry.enabled' => true, 'eams.membership.expiry.grace_days' => 0]);
        $this->on('2027-01-20');
        $this->artisan('eams:memberships:expire')->assertSuccessful();
        $this->assertSame(MembershipStatus::Expired, $this->member->fresh()->status);

        $this->capture($this->order());

        $new = MemberMembership::query()->where('member_id', $this->member->id)->latest('id')->first();
        $this->assertSame('2027-01-20', $new->starts_on->toDateString());
        $this->assertSame('2028-01-19', $new->expires_on->toDateString());
        $this->assertSame(MembershipStatus::Approved, $this->member->fresh()->status);
        $this->assertNotNull(CardService::current($this->member->fresh()));
        $this->assertSame(['active', 'superseded'], MemberMembership::query()->where('member_id', $this->member->id)->orderBy('status')->pluck('status')->all());
    }

    public function test_the_fee_is_the_plans_fee_when_the_order_is_created(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $first = $this->order();
        $this->assertSame($first->id, $this->order()->id, 'An unfinished order is reused.');

        $this->plan->forceFill(['renewal_fee' => '300.00'])->save();
        $second = $this->order();
        $this->assertSame('300.00', $second->amount);
        $this->assertSame(PaymentStatus::Expired, $first->fresh()->status);

        // A wrong amount never renews.
        $this->capture($second, 100);
        $this->assertSame(1, MemberMembership::query()->where('member_id', $this->member->id)->count());
        $this->assertContains('amount_mismatch', $this->flags($second));
    }

    public function test_a_second_payment_for_the_same_period_is_flagged_and_not_applied(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $first = $this->order();
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');
        $second = $this->order();

        $this->capture($second);
        $this->capture($first); // the first order was paid late after all

        $this->assertSame(2, MemberMembership::query()->where('member_id', $this->member->id)->count(), 'One renewal only.');
        $this->assertSame(1, MembershipPayment::query()->count());
        $this->assertSame(PaymentStatus::Paid, $first->fresh()->status, 'The money was received, so it is recorded.');
        $this->assertContains('duplicate_capture', $this->flags($first));
        $this->assertTrue($first->fresh()->metadata['review_required']);

        // The same webhook again changes nothing.
        $this->capture($second);
        $this->assertSame(2, MemberMembership::query()->where('member_id', $this->member->id)->count());
    }

    public function test_money_for_an_old_period_is_not_applied_to_a_newer_one(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $tx = $this->order();

        // The fee becomes zero and the member renews for free meanwhile.
        $this->plan->forceFill(['renewal_fee' => '0.00'])->save();
        app(RenewalService::class)->renewFree($this->member->fresh(), $this->member->user);
        $this->capture($tx);

        $this->assertSame(2, MemberMembership::query()->where('member_id', $this->member->id)->count());
        $this->assertContains('already_renewed', $this->flags($tx));
        $this->assertSame(0, MembershipPayment::query()->count());
    }

    public function test_a_suspended_member_is_not_renewed_and_is_not_charged_twice(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $tx = $this->order();
        app(MemberManagementService::class)->suspend($this->member, 'Test', $this->admin);
        $this->capture($tx);

        $this->assertSame(MembershipStatus::Suspended, $this->member->fresh()->status, 'Paying does not lift a suspension.');
        $this->assertSame(1, MemberMembership::query()->where('member_id', $this->member->id)->count());
        $this->assertContains('member_not_renewable', $this->flags($tx));
        $this->assertTrue($tx->fresh()->metadata['review_required']);

        // Reactivated: the received money waits for review, so no second charge ...
        app(MemberManagementService::class)->reactivate($this->member->fresh(), null, $this->admin);
        try {
            $this->order();
            $this->fail('A second payment must not be possible while the first waits for review.');
        } catch (PaymentDenied $e) {
            $this->assertSame('members.renewal.errors.payment_in_review', $e->messageKey);
        }

        // ... and after the refund is recorded the member can pay and is renewed.
        app(RefundService::class)->record($tx->fresh(), '250.00', 'Not applied', null, $this->admin);
        $again = $this->order();
        $this->capture($again);
        $this->assertSame(2, MemberMembership::query()->where('member_id', $this->member->id)->count());
        $this->assertNotContains('duplicate_capture', $this->flags($again));
        $this->assertSame($again->id, MembershipPayment::query()->sole()->payment_transaction_id);
    }

    public function test_nobody_can_pay_or_renew_for_another_member(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $stranger = $this->applicant();

        foreach ([
            fn () => app(PaymentService::class)->startRenewalPayment($this->member->fresh(), $stranger),
            fn () => app(RenewalService::class)->renewFree($this->member->fresh(), $stranger),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Must be refused.');
            } catch (PaymentDenied|AdminActionDenied) {
                $this->addToAssertionCount(1);
            }
        }

        $tx = $this->order();
        $this->app['auth']->forgetGuards();
        $this->actingAs($stranger, 'web')->get(route('member.payments.checkout', $tx))->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get('/member/renewal')->assertRedirect(route('login'));
        $this->actingAs($stranger, 'web')->get('/member/renewal')->assertRedirect(route('member.application.show'));
    }

    public function test_failed_payment_sends_the_member_back_to_the_renewal_page(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        $tx = $this->order();
        $this->postWebhook($this->paymentEvent('payment.failed', $this->gatewayPayment($tx->gateway_order_id, 'failed', 25000)))->assertOk();

        Notification::assertSentTo($this->member->user, PaymentFailed::class, fn (PaymentFailed $n) => str_contains($n->toMail($this->member->user)->actionUrl, '/member/renewal'));
        $this->asMember($this->member)->get(route('member.payments.checkout', $tx))->assertRedirect(route('member.renewal.show'));
        $this->assertSame(1, MemberMembership::query()->where('member_id', $this->member->id)->count());
    }

    public function test_without_a_gateway_a_fee_cannot_be_skipped(): void
    {
        $this->openWindow();
        $this->on('2026-12-20');
        config(['payments.razorpay.key_id' => null, 'payments.razorpay.key_secret' => null]);
        $this->app->forgetInstance(\App\Services\Payments\Gateway\PaymentGatewayInterface::class);

        $this->asMember($this->member)->post('/member/renewal')->assertSessionHas('error', __('payments.errors.unavailable'));
        $this->assertSame(1, MemberMembership::query()->where('member_id', $this->member->id)->count());

        $this->expectExceptionObject(new AdminActionDenied('members.renewal.errors.fee_due'));
        app(RenewalService::class)->renewFree($this->member->fresh(), $this->member->user);
    }

    // ---- Free renewal ---------------------------------------------------------------

    public function test_free_renewal_works_once(): void
    {
        $this->plan->forceFill(['renewal_fee' => '0.00'])->save();
        $this->openWindow(400, 15); // wider than the validity: renewals must still not stack
        $this->on('2026-12-20');

        $this->asMember($this->member)->get('/member/renewal')->assertOk()->assertSee(__('members.renewal.renew'));
        $this->post('/member/renewal')->assertSessionHas('status', __('members.renewal.done'));
        $this->post('/member/renewal')->assertSessionHas('error', __('members.renewal.errors.not_open'));

        $periods = MemberMembership::query()->where('member_id', $this->member->id)->orderBy('id')->get();
        $this->assertCount(2, $periods);
        $this->assertSame('0.00', $periods[1]->renewal_fee);
        $this->assertSame(0, PaymentTransaction::query()->count());
        $this->assertSame(1, MembershipCard::query()->where('member_id', $this->member->id)->where('status', 'active')->count());
    }

    // ---- Expiry job -------------------------------------------------------------------

    public function test_expiry_job_is_off_until_it_is_fully_configured(): void
    {
        $this->on('2028-06-01');
        foreach ([[false, null], [true, null], [false, 0], [true, -1], [true, '0']] as [$enabled, $grace]) {
            config(['eams.membership.expiry.enabled' => $enabled, 'eams.membership.expiry.grace_days' => $grace]);
            $this->assertFalse(MembershipExpiryService::isEnabled());
            $this->artisan('eams:memberships:expire')->assertSuccessful();
            $this->assertSame(0, app(MembershipExpiryService::class)->run());
        }
        $this->assertSame(MembershipStatus::Approved, $this->member->fresh()->status);
        $this->assertSame('active', MemberMembership::query()->sole()->status);
    }

    public function test_expiry_job_expires_after_the_last_valid_day_and_grace(): void
    {
        config(['eams.membership.expiry.enabled' => true, 'eams.membership.expiry.grace_days' => 10]);
        $token = CardService::current($this->member)->verification_token;

        $this->on('2027-01-19'); // last day of grace
        $this->assertSame(0, app(MembershipExpiryService::class)->run());
        $this->on('2027-01-20');
        $this->assertSame(1, app(MembershipExpiryService::class)->run());
        $this->assertSame(0, app(MembershipExpiryService::class)->run(), 'Running again changes nothing.');

        $this->assertSame(MembershipStatus::Expired, $this->member->fresh()->status);
        $this->assertSame('expired', MemberMembership::query()->sole()->status);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'membership.expired')->count());
        $this->get('/verify/'.$token)->assertSee(__('cards.verify.not_valid'));
    }

    public function test_expiry_job_leaves_suspended_renewed_and_lifetime_members_alone(): void
    {
        config(['eams.membership.expiry.enabled' => true, 'eams.membership.expiry.grace_days' => 0]);
        $this->openWindow();
        $lifetime = $this->approvedMember($this->admin, MembershipPlan::factory()->free()->create(['validity_months' => null]));
        $suspended = $this->approvedMember($this->admin, $this->plan);
        app(MemberManagementService::class)->suspend($suspended, 'Test', $this->admin);

        $this->on('2026-12-20');
        $this->capture($this->order()); // renewed until 9 Jan 2028

        $this->on('2027-03-01');
        $this->assertSame(0, app(MembershipExpiryService::class)->run());
        $this->assertSame(MembershipStatus::Approved, $this->member->fresh()->status);
        $this->assertSame(MembershipStatus::Approved, $lifetime->fresh()->status);
        $this->assertSame(MembershipStatus::Suspended, $suspended->fresh()->status);

        // Reactivated after its validity ended: the next run expires it.
        app(MemberManagementService::class)->reactivate($suspended->fresh(), null, $this->admin);
        $this->assertSame(1, app(MembershipExpiryService::class)->run());
        $this->assertSame(MembershipStatus::Expired, $suspended->fresh()->status);
    }
}
