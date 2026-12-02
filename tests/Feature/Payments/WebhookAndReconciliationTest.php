<?php

namespace Tests\Feature\Payments;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\PaymentReceipt;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhook;
use App\Models\User;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsApplications;
use Tests\Concerns\FakesRazorpay;
use Tests\TestCase;

/**
 * Roadmap Phase 7: duplicate webhook, invalid webhook signature, payment
 * timeout, late capture after timeout, reconciliation.
 */
class WebhookAndReconciliationTest extends TestCase
{
    use BuildsApplications, FakesRazorpay, RefreshDatabase;

    private User $user;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Notification::fake();
        $this->fakeRazorpay();
        $this->createMasterOptions();

        $this->user = $this->applicant();
        $this->member = $this->completeDraft($this->user, MembershipPlan::factory()->create(['registration_fee' => '250.00']));
    }

    private function order(): PaymentTransaction
    {
        return app(PaymentService::class)->startRegistrationPayment($this->member->fresh(), $this->user);
    }

    public function test_captured_webhook_marks_paid_once_even_when_delivered_twice(): void
    {
        $tx = $this->order();
        $event = $this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000));

        $this->postWebhook($event, 'evt_DUPLICATE1')->assertOk();
        $this->postWebhook($event, 'evt_DUPLICATE1')->assertOk();
        // Razorpay may also send order.paid for the same capture (another event id).
        $this->postWebhook(array_replace($event, ['event' => 'order.paid']), 'evt_ORDERPAID1')->assertOk();

        $tx->refresh();
        $this->assertSame(PaymentStatus::Paid, $tx->status);
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(1, MembershipPayment::query()->count());
        $this->assertSame(2, PaymentWebhook::query()->where('signature_valid', true)->count());
        $this->assertSame(1, PaymentWebhook::query()->where('gateway_event_id', 'evt_DUPLICATE1')->count());
        $this->assertNotNull(PaymentWebhook::query()->where('gateway_event_id', 'evt_DUPLICATE1')->value('processed_at'));
        $this->assertSame($tx->id, PaymentWebhook::query()->where('gateway_event_id', 'evt_DUPLICATE1')->value('payment_transaction_id'));
        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);
        $this->assertFalse((bool) ($tx->metadata['review_required'] ?? false));
    }

    public function test_invalid_webhook_signature_is_rejected_and_nothing_is_stored_from_it(): void
    {
        $tx = $this->order();
        $event = $this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000));

        $this->postWebhook($event, 'evt_FORGED', str_repeat('a', 64))->assertStatus(400);
        $this->postWebhook($event, 'evt_FORGED2', '')->assertStatus(400);

        $this->assertSame(PaymentStatus::Created, $tx->fresh()->status);
        $rejected = PaymentWebhook::query()->where('signature_valid', false)->get();
        $this->assertCount(2, $rejected);
        $this->assertSame(['rejected' => true], $rejected->first()->payload);
        $this->assertNull($rejected->first()->gateway_event_id);
        $this->assertSame(0, PaymentReceipt::query()->count());
    }

    public function test_signed_but_unusable_webhooks(): void
    {
        // Valid signature, unknown order: stored, no transaction touched.
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment('order_UNKNOWN', 'captured', 25000)))->assertOk();
        $this->assertNull(PaymentWebhook::query()->sole()->payment_transaction_id);

        // Valid signature over a body that is not JSON.
        $raw = 'not json';
        $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, self::RZP_WEBHOOK_SECRET),
        ], $raw)->assertStatus(400);
    }

    public function test_failed_webhook_marks_the_order_failed(): void
    {
        $tx = $this->order();
        $this->postWebhook($this->paymentEvent('payment.failed', $this->gatewayPayment($tx->gateway_order_id, 'failed', 25000)))->assertOk();

        $this->assertSame(PaymentStatus::Failed, $tx->fresh()->status);
        $this->assertSame(MembershipStatus::Draft, $this->member->fresh()->status);
    }

    public function test_gateway_refund_event_flags_the_payment_for_an_administrator(): void
    {
        $tx = $this->order();
        $payment = $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000);
        $this->postWebhook($this->paymentEvent('payment.captured', $payment));

        $this->postWebhook([
            'entity' => 'event', 'event' => 'refund.processed', 'contains' => ['refund', 'payment'],
            'payload' => ['refund' => ['entity' => ['id' => 'rfnd_TEST1', 'payment_id' => $payment['id'], 'amount' => 25000]]],
        ])->assertOk();

        $tx->refresh();
        $this->assertSame(PaymentStatus::Paid, $tx->status); // refunds are recorded by an administrator (BD-11)
        $this->assertTrue($tx->metadata['review_required']);
        $this->assertSame('gateway_refund', collect($tx->metadata['flags'])->last()['reason']);
    }

    public function test_payment_timeout_expires_the_order_and_allows_a_new_one(): void
    {
        $tx = $this->order();
        $this->travel((int) config('payments.order_expiry_minutes') + 1)->minutes();

        $this->artisan('eams:payments:reconcile')->assertSuccessful();

        $tx->refresh();
        $this->assertSame(PaymentStatus::Expired, $tx->status);
        $this->assertNotNull($tx->reconciled_at);

        $this->actingAs($this->user, 'web')->get("/member/payments/{$tx->reference}/checkout")
            ->assertRedirect(route('member.application.show'));

        $new = $this->order();
        $this->assertNotSame($tx->id, $new->id);
        $this->assertSame(PaymentStatus::Created, $new->status);
    }

    public function test_an_expired_checkout_session_cannot_be_used(): void
    {
        $tx = $this->order();
        $this->travel((int) config('payments.order_expiry_minutes') + 1)->minutes();

        $this->actingAs($this->user, 'web')->get("/member/payments/{$tx->reference}/checkout")
            ->assertRedirect(route('member.application.review'))
            ->assertSessionHas('error', __('payments.errors.expired'));
    }

    public function test_late_capture_after_timeout_is_recorded_as_paid(): void
    {
        $tx = $this->order();
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');
        $this->assertSame(PaymentStatus::Expired, $tx->fresh()->status);

        // The member's bank completed the payment after all.
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000)))->assertOk();

        $tx->refresh();
        $this->assertSame(PaymentStatus::Paid, $tx->status);
        $this->assertSame('late_capture', $tx->metadata['flags'][0]['reason']);
        $this->assertFalse((bool) ($tx->metadata['review_required'] ?? false));
        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);
        $this->assertSame(1, PaymentReceipt::query()->count());
    }

    public function test_late_capture_for_something_already_paid_is_flagged_for_refund_review(): void
    {
        $first = $this->order();
        $this->travel(2)->hours();
        $this->artisan('eams:payments:reconcile');

        $second = $this->order();
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($second->gateway_order_id, 'captured', 25000)));
        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);

        // Now the first, expired order is captured too: money taken twice.
        $this->postWebhook($this->paymentEvent('payment.captured', $this->gatewayPayment($first->gateway_order_id, 'captured', 25000)));

        $first->refresh();
        $this->assertSame(PaymentStatus::Paid, $first->status);
        $this->assertTrue($first->metadata['review_required']);
        $this->assertContains('duplicate_capture', array_column($first->metadata['flags'], 'reason'));
        $this->assertSame(2, PaymentReceipt::query()->count());               // both amounts were received
        $this->assertSame(1, MembershipPayment::query()->count());            // the application is paid once
        $this->assertSame(1, PaymentTransaction::query()->where('metadata->review_required', true)->count());
    }

    public function test_reconciliation_confirms_a_pending_payment_with_the_gateway(): void
    {
        $tx = $this->order();
        $tx->forceFill(['status' => PaymentStatus::Pending])->save();
        $this->gatewayPayment($tx->gateway_order_id, 'failed', 25000);   // an earlier failed attempt
        $this->gatewayPayment($tx->gateway_order_id, 'captured', 25000); // then a capture

        $this->artisan('eams:payments:reconcile')->assertSuccessful();

        $tx->refresh();
        $this->assertSame(PaymentStatus::Paid, $tx->status);
        $this->assertNotNull($tx->reconciled_at);
        $this->assertSame(MembershipStatus::Submitted, $this->member->fresh()->status);
    }

    public function test_reconciliation_keeps_authorized_payments_open_and_survives_an_outage(): void
    {
        $tx = $this->order();
        $this->gatewayPayment($tx->gateway_order_id, 'authorized', 25000);
        $this->travel(2)->hours();

        $this->artisan('eams:payments:reconcile');
        $this->assertSame(PaymentStatus::Pending, $tx->fresh()->status); // waiting for the capture

        $this->gatewayDown = true;
        $this->artisan('eams:payments:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Pending, $tx->fresh()->status);
    }

    public function test_reconciliation_does_nothing_without_credentials(): void
    {
        config(['payments.razorpay.key_id' => null]);

        $this->artisan('eams:payments:reconcile')->assertSuccessful();
        $this->assertSame(0, PaymentTransaction::query()->count());
    }
}
