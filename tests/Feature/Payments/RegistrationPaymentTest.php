<?php

namespace Tests\Feature\Payments;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\PaymentReceipt;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\Payments\PaymentFailed;
use App\Notifications\Payments\PaymentSucceeded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 7: successful payment, failed payment, invalid callback
 * signature, amount tampering — through the member screens and the real
 * RazorpayGateway (HTTP faked).
 */
class RegistrationPaymentTest extends TestCase
{
    use BuildsApplications, FakesRazorpay, RefreshDatabase;

    private User $user;

    private Member $member;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->fakeRazorpay();
        $this->createMasterOptions();

        $this->user = $this->applicant();
        $this->plan = MembershipPlan::factory()->create(['registration_fee' => '500.00']);
        $this->member = $this->completeDraft($this->user, $this->plan);
        $this->actingAs($this->user, 'web');
    }

    private function startPayment(array $extra = []): PaymentTransaction
    {
        $this->post('/member/payments/registration', $extra)->assertRedirect();

        return PaymentTransaction::query()->latest('id')->firstOrFail();
    }

    private function sendCallback(PaymentTransaction $tx, string $paymentId, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        return $this->post("/member/payments/{$tx->reference}/callback", [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => $tx->gateway_order_id,
            'razorpay_signature' => $signature ?? $this->checkoutSignature($tx->gateway_order_id, $paymentId),
        ]);
    }

    public function test_successful_payment_submits_the_application_and_issues_a_receipt(): void
    {
        $this->get('/member/application/review')->assertOk()->assertSee(__('payments.member.pay_now', ['amount' => '₹500.00']));

        $tx = $this->startPayment();
        $this->assertSame(PaymentStatus::Created, $tx->status);
        $this->assertSame('500.00', $tx->amount);
        $this->assertSame($this->member->getMorphClass(), $tx->payable_type);
        $this->assertSame($this->member->id, $tx->payable_id);
        $this->assertMatchesRegularExpression('/^PAY-[0-9A-Z]{16}$/', $tx->reference);
        $this->assertNotNull($tx->gateway_order_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/orders') && $r['amount'] === 50000 && $r['currency'] === 'INR');

        $checkout = $this->get("/member/payments/{$tx->reference}/checkout")->assertOk()
            ->assertSee(self::RZP_KEY_ID)->assertSee($tx->gateway_order_id);
        $this->assertStringNotContainsString(self::RZP_KEY_SECRET, $checkout->getContent());
        $this->assertStringNotContainsString(self::RZP_WEBHOOK_SECRET, $checkout->getContent());

        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000);
        $this->sendCallback($tx, $payment['id'])
            ->assertRedirect(route('member.application.show'))
            ->assertSessionHas('status', __('payments.messages.paid'));

        $tx->refresh();
        $this->assertSame(PaymentStatus::Paid, $tx->status);
        $this->assertSame($payment['id'], $tx->gateway_payment_id);
        $this->assertNotNull($tx->paid_at);
        $this->assertNotNull($tx->signature_verified_at);

        $member = $this->member->fresh();
        $this->assertSame(MembershipStatus::Submitted, $member->status);
        $this->assertNotNull($member->registration_reference);

        $this->assertSame('RCPT-000001', $tx->receipt->receipt_number);
        $this->assertSame('500.00', $tx->receipt->amount);
        $this->assertSame('Asha Kumari Verma', $tx->receipt->payer_name);
        $this->assertSame(1, MembershipPayment::query()->where('payment_transaction_id', $tx->id)->count());

        Notification::assertSentTo($this->user, PaymentSucceeded::class);
        $this->get('/member/payments')->assertOk()->assertSee($tx->reference)->assertSee('RCPT-000001');
    }

    public function test_failed_payment_can_be_retried_with_a_new_order(): void
    {
        $tx = $this->startPayment();
        $failed = $this->gatewayPayment($tx->gateway_order_id, 'failed', 50000);

        // The widget reports a failure: the server asks the gateway.
        $this->post("/member/payments/{$tx->reference}/check")
            ->assertRedirect(route('member.application.show'))
            ->assertSessionHas('error', __('payments.messages.failed'));

        $tx->refresh();
        $this->assertSame(PaymentStatus::Failed, $tx->status);
        $this->assertSame('BAD_REQUEST_ERROR', $tx->failure_code);
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);
        Notification::assertSentTo($this->user, PaymentFailed::class);
        $this->assertNotNull($failed);

        $retry = $this->startPayment();
        $this->assertNotSame($tx->id, $retry->id);
        $this->assertNotSame($tx->gateway_order_id, $retry->gateway_order_id);
        $this->assertSame(PaymentStatus::Created, $retry->status);
    }

    public function test_invalid_callback_signature_marks_nothing_paid(): void
    {
        $tx = $this->startPayment();
        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000);

        $this->sendCallback($tx, $payment['id'], str_repeat('0', 64))
            ->assertRedirect(route('member.application.review'))
            ->assertSessionHas('error', __('payments.messages.invalid'));

        // Mismatched order id with a "valid looking" signature for another order.
        $this->post("/member/payments/{$tx->reference}/callback", [
            'razorpay_payment_id' => $payment['id'],
            'razorpay_order_id' => 'order_OTHER',
            'razorpay_signature' => $this->checkoutSignature('order_OTHER', $payment['id']),
        ])->assertSessionHas('error', __('payments.messages.invalid'));

        $tx->refresh();
        $this->assertSame(PaymentStatus::Created, $tx->status);
        $this->assertNull($tx->gateway_payment_id);
        $this->assertTrue($tx->metadata['review_required']);
        $this->assertSame('invalid_callback_signature', $tx->metadata['flags'][0]['reason']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/v1/payments/'));
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);
        $this->assertSame(0, PaymentReceipt::query()->count());
    }

    public function test_a_payment_belonging_to_someone_else_is_not_found(): void
    {
        $tx = $this->startPayment();
        $other = $this->applicant();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web');

        $this->get("/member/payments/{$tx->reference}/checkout")->assertNotFound();
        $this->post("/member/payments/{$tx->reference}/callback", [
            'razorpay_payment_id' => 'pay_X', 'razorpay_order_id' => (string) $tx->gateway_order_id, 'razorpay_signature' => 'x',
        ])->assertNotFound();
        $this->get("/member/payments/{$tx->reference}/receipt")->assertNotFound();
    }

    public function test_amounts_from_the_client_are_ignored_and_mismatched_captures_are_not_paid(): void
    {
        $tx = $this->startPayment(['amount' => '1', 'currency' => 'USD', 'purpose' => 'nomination_fee']);
        $this->assertSame('500.00', $tx->amount);
        $this->assertSame('INR', $tx->currency);
        $this->assertSame('registration_fee', $tx->purpose);

        // Gateway reports a capture of a different amount (e.g. a tampered order).
        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 100);
        $this->sendCallback($tx, $payment['id']);

        $tx->refresh();
        $this->assertNotSame(PaymentStatus::Paid, $tx->status);
        $this->assertSame('amount_mismatch', $tx->failure_code);
        $this->assertTrue($tx->metadata['review_required']);
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);

        // Wrong currency is refused the same way.
        $retry = $this->startPayment();
        $usd = $this->gatewayPayment($retry->gateway_order_id, 'captured', 50000, 'USD');
        $this->sendCallback($retry, $usd['id']);
        $this->assertSame('amount_mismatch', $retry->fresh()->failure_code);
        $this->assertSame(0, PaymentReceipt::query()->count());
    }

    public function test_authorized_payment_stays_pending_until_the_capture_webhook(): void
    {
        $tx = $this->startPayment();
        $payment = $this->gatewayPayment($tx->gateway_order_id, 'authorized', 50000);

        $this->sendCallback($tx, $payment['id'])->assertSessionHas('status', __('payments.messages.pending'));
        $this->assertSame(PaymentStatus::Pending, $tx->fresh()->status);
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);

        // While pending, no second order can be opened.
        $this->post('/member/payments/registration')->assertSessionHas('error', __('payments.errors.in_progress'));

        $payment['status'] = 'captured';
        $this->postWebhook($this->paymentEvent('payment.captured', $payment))->assertOk();

        $this->assertSame(PaymentStatus::Paid, $tx->fresh()->status);
        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);
    }

    public function test_a_fresh_open_order_is_reused(): void
    {
        $first = $this->startPayment();
        $second = $this->startPayment();

        $this->assertSame($first->id, $second->id);
        $this->assertCount(1, $this->gatewayOrders);
    }

    public function test_gateway_outage_when_creating_the_order(): void
    {
        $this->gatewayDown = true;
        $this->post('/member/payments/registration')
            ->assertRedirect(route('member.application.review'))
            ->assertSessionHas('error', __('payments.errors.gateway_unavailable'));

        $tx = PaymentTransaction::query()->sole();
        $this->assertSame(PaymentStatus::Failed, $tx->status);
        $this->assertSame('order_not_created', $tx->failure_code);

        $this->gatewayDown = false;
        $this->assertNotSame($tx->id, $this->startPayment()->id);
    }

    public function test_payment_is_off_without_gateway_credentials(): void
    {
        config(['payments.razorpay.key_secret' => null]);

        $this->get('/member/application/review')->assertOk()->assertSee(__('payments.member.unavailable'));
        $this->post('/member/payments/registration')->assertSessionHas('error', __('payments.errors.unavailable'));
        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_payment_needs_a_complete_application_and_an_outstanding_fee(): void
    {
        $this->member->forceFill(['institution_name' => null])->save();
        $this->post('/member/payments/registration')->assertSessionHas('error', __('payments.errors.application_incomplete'));
        $this->member->forceFill(['institution_name' => 'Restored School'])->save();

        $free = MembershipPlan::factory()->free()->create();
        $this->member->forceFill(['membership_plan_id' => $free->id])->save();
        $this->post('/member/payments/registration')->assertSessionHas('error', __('payments.errors.no_fee'));

        $this->assertSame(0, PaymentTransaction::query()->count());
    }

    public function test_paid_application_cannot_be_paid_again(): void
    {
        $tx = $this->startPayment();
        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 50000);
        $this->sendCallback($tx, $payment['id']);

        $this->post('/member/payments/registration')->assertSessionHas('error');
        $this->assertSame(1, PaymentTransaction::query()->count());
    }
}
