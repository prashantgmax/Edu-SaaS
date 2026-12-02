<?php

namespace Tests\Feature\Payments;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\Payments\PaymentFailed;
use App\Notifications\Payments\PaymentSucceeded;
use App\Services\Membership\ApplicationDenied;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationPayment;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * A registration payment only ever counts for the plan it was made for.
 */
class PaymentPlanBindingTest extends TestCase
{
    use BuildsApplications, FakesRazorpay, RefreshDatabase;

    private User $user;

    private Member $member;

    private MembershipPlan $cheap;

    private MembershipPlan $expensive;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->fakeRazorpay();
        $this->createMasterOptions();

        $this->user = $this->applicant();
        $this->cheap = MembershipPlan::factory()->create(['registration_fee' => '1.00']);
        $this->expensive = MembershipPlan::factory()->create(['registration_fee' => '5000.00']);
        $this->member = $this->completeDraft($this->user, $this->cheap);
    }

    public function test_late_capture_of_a_cheap_order_does_not_pay_for_another_plan(): void
    {
        $tx = app(PaymentService::class)->startRegistrationPayment($this->member->fresh(), $this->user);

        // Let the cheap order expire, switch to the expensive plan, then pay the old order.
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');
        $this->assertSame(PaymentStatus::Expired, $tx->fresh()->status);
        app(MembershipApplicationService::class)->choosePlan($this->member->fresh(), $this->expensive);

        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 100)))->assertOk();

        $member = $this->member->fresh();
        $this->assertSame(PaymentStatus::Paid, $tx->fresh()->status, 'The money was received, so it is recorded.');
        $this->assertSame(MembershipStatus::Draft, $member->status, 'A 1.00 payment must not submit a 5000.00 application.');
        $this->assertNotSame(RegistrationPayment::PAID, RegistrationPayment::status($member));
        $this->assertTrue((bool) ($tx->fresh()->metadata['review_required'] ?? false));
        $this->assertContains('plan_changed', array_column($tx->fresh()->metadata['flags'], 'reason'));
        $this->assertSame(0, MembershipPayment::query()->count(), 'Not linked to the application.');

        // The right plan can still be paid, and is not mistaken for a duplicate.
        $right = app(PaymentService::class)->startRegistrationPayment($member, $this->user);
        $this->assertSame('5000.00', $right->amount);
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($right->gateway_order_id, 'captured', 500000)))->assertOk();

        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);
        $this->assertFalse((bool) ($right->fresh()->metadata['review_required'] ?? false));
        $this->assertSame($right->id, MembershipPayment::query()->sole()->payment_transaction_id);
    }

    public function test_failed_order_captured_late_after_switching_plans_is_not_applied_either(): void
    {
        $tx = app(PaymentService::class)->startRegistrationPayment($this->member->fresh(), $this->user);
        $this->postWebhook($this->paymentEvent('payment.failed', $this->gatewayPayment($tx->gateway_order_id, 'failed', 100)));
        app(MembershipApplicationService::class)->choosePlan($this->member->fresh(), $this->expensive);

        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 100)));

        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);
        $this->assertContains('plan_changed', array_column($tx->fresh()->metadata['flags'], 'reason'));
    }

    public function test_the_plan_is_fixed_while_it_is_paid(): void
    {
        $tx = app(PaymentService::class)->startRegistrationPayment($this->member->fresh(), $this->user);
        // Something else is still missing, so the paid application stays a Draft.
        $this->member->forceFill(['institution_name' => null])->save();
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 100)));
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);
        $this->assertSame(RegistrationPayment::PAID, RegistrationPayment::status($this->member->fresh()));

        $this->expectExceptionObject(new ApplicationDenied('membership.application.errors.plan_locked'));
        app(MembershipApplicationService::class)->choosePlan($this->member->fresh(), $this->expensive);
    }

    public function test_payment_notices_use_only_srs_channels_and_promise_nothing_about_the_money(): void
    {
        $tx = app(PaymentService::class)->startRegistrationPayment($this->member->fresh(), $this->user);

        // SRS §13: Payment Success / Failure → WhatsApp / Email (WhatsApp: Phase 20).
        $this->assertSame(['mail'], (new PaymentSucceeded($tx))->via($this->user));
        $this->assertSame(['mail'], (new PaymentFailed($tx))->via($this->user));

        foreach (['payments.messages.failed', 'payments.messages.invalid', 'payments.notifications.failed.line'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/no money was taken|refunded/i', __($key, [], 'en'));
        }
    }
}
