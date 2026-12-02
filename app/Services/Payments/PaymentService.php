<?php

namespace App\Services\Payments;

use App\Enums\NominationStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Nomination;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhook;
use App\Models\User;
use App\Notifications\Payments\PaymentFailed;
use App\Notifications\Payments\PaymentSucceeded;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Membership\ApplicationChecklist;
use App\Services\Membership\RegistrationPayment;
use App\Services\Membership\RenewalService;
use App\Services\Nominations\NominationService;
use App\Services\Payments\Gateway\GatewayPayment;
use App\Services\Payments\Gateway\GatewayUnavailable;
use App\Services\Payments\Gateway\PaymentGatewayInterface;
use App\Services\Payments\Handlers\NominationFeeHandler;
use App\Services\Payments\Handlers\PaymentPurposeHandler;
use App\Services\Payments\Handlers\RegistrationFeeHandler;
use App\Services\Payments\Handlers\RenewalFeeHandler;
use App\Support\Money;
use App\Support\RandomCode;
use App\Support\Sequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Payments (SRS §7, roadmap Phase 7).
 *
 * Internal payable → amount from configuration (never the client) →
 * payment_transactions (created) → gateway order → checkout → callback
 * (signature) / webhook (signature) → gateway confirmation (captured,
 * amount and currency match) → Paid (idempotent, row-locked) → domain
 * update → receipt → notification.
 *
 * Guarantees:
 *  - Paid only from a verified source: callback signature + the gateway's
 *    own payment record, a signature-verified webhook, or reconciliation
 *    (gateway API). A browser response alone never marks anything paid.
 *  - One open order per payable + purpose (MySQL unique key); orders expire.
 *  - Duplicate webhooks are ignored (unique gateway event id).
 *  - A capture that arrives after expiry is recorded (the money was taken);
 *    a second capture for something already paid is flagged for a refund
 *    review — refunds are only RECORDED by an administrator (BD-11).
 */
final class PaymentService
{
    public const OPEN = [PaymentStatus::Created, PaymentStatus::Pending];

    public const SETTLED = [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded];

    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly ReceiptService $receipts,
        private readonly ApplicationChecklist $checklist,
        private readonly RegistrationFeeHandler $registrationFee,
        private readonly RenewalFeeHandler $renewalFee,
        private readonly RenewalService $renewals,
        private readonly NominationFeeHandler $nominationFee,
    ) {}

    public function isAvailable(): bool
    {
        return $this->gateway->isConfigured();
    }

    public function gateway(): PaymentGatewayInterface
    {
        return $this->gateway;
    }

    // ------------------------------------------------------------------
    // Starting a payment
    // ------------------------------------------------------------------

    /**
     * Registration fee for the member's Draft application. Paid last: every
     * other item of the application must be complete.
     *
     * @throws PaymentDenied
     */
    public function startRegistrationPayment(Member $member, User $user): PaymentTransaction
    {
        if ($member->user_id !== $user->getKey()) {
            throw new PaymentDenied('payments.errors.not_yours');
        }

        if (! $member->isDraft()) {
            throw new PaymentDenied('membership.application.errors.not_editable');
        }

        $plan = $member->membershipPlan;
        if ($plan === null || ! $plan->requiresPayment(MembershipPlan::PURPOSE_REGISTRATION)) {
            throw new PaymentDenied('payments.errors.no_fee');
        }

        if (RegistrationPayment::status($member) === RegistrationPayment::PAID) {
            throw new PaymentDenied('payments.errors.already_paid');
        }

        $others = array_diff($this->checklist->blockers($member), ['membership.checklist.payment_required', 'membership.checklist.payment_pending']);
        if ($others !== []) {
            throw new PaymentDenied('payments.errors.application_incomplete');
        }

        return $this->openOrder($member, PaymentTransaction::PURPOSE_REGISTRATION_FEE, $plan->feeFor(MembershipPlan::PURPOSE_REGISTRATION), $user, [
            'membership_plan_id' => $plan->getKey(),
            'plan_code' => $plan->code,
        ]);
    }

    /**
     * Renewal fee for the member's current period (plan's renewal fee now).
     *
     * @throws PaymentDenied
     */
    public function startRenewalPayment(Member $member, User $user): PaymentTransaction
    {
        if ($member->user_id !== $user->getKey()) {
            throw new PaymentDenied('payments.errors.not_yours');
        }

        $period = $this->renewals->currentPeriod($member);
        if ($period === null || $this->renewals->state($member, $period) !== RenewalService::OPEN) {
            throw new PaymentDenied('members.renewal.errors.not_open');
        }

        $plan = $period->membershipPlan;
        if (! $plan->requiresPayment(MembershipPlan::PURPOSE_RENEWAL)) {
            throw new PaymentDenied('payments.errors.no_fee');
        }

        // Money already received for this period (even if it could not be
        // applied and waits for review) must not be taken a second time.
        $received = PaymentTransaction::query()
            ->where('payable_type', $period->getMorphClass())->where('payable_id', $period->getKey())
            ->where('purpose', PaymentTransaction::PURPOSE_RENEWAL_FEE)
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded])
            ->exists();
        if ($received) {
            throw new PaymentDenied('members.renewal.errors.payment_in_review');
        }

        return $this->openOrder($period, PaymentTransaction::PURPOSE_RENEWAL_FEE, $plan->feeFor(MembershipPlan::PURPOSE_RENEWAL), $user, [
            'membership_plan_id' => $plan->getKey(),
            'plan_code' => $plan->code,
        ]);
    }

    /**
     * Nomination fee (the amount fixed when the form was submitted), only
     * inside the nomination window.
     *
     * @throws PaymentDenied
     */
    public function startNominationPayment(Nomination $nomination, User $user): PaymentTransaction
    {
        $member = Member::query()->findOrFail($nomination->member_id);
        if ($member->user_id !== $user->getKey()) {
            throw new PaymentDenied('payments.errors.not_yours');
        }
        if ($nomination->status !== NominationStatus::PaymentPending || $nomination->fee_amount === null) {
            throw new PaymentDenied('nominations.errors.not_payable');
        }
        if (! NominationService::isEligibleMember($member)) {
            throw new PaymentDenied('nominations.errors.not_eligible');
        }
        if (! ElectionLifecycle::nominationsOpen($nomination->election()->firstOrFail())) {
            throw new PaymentDenied('nominations.errors.not_open');
        }

        // Money already received (even if it waits for review) is not taken twice.
        $received = PaymentTransaction::query()
            ->where('payable_type', $nomination->getMorphClass())->where('payable_id', $nomination->getKey())
            ->where('purpose', PaymentTransaction::PURPOSE_NOMINATION_FEE)
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded])
            ->exists();
        if ($received) {
            throw new PaymentDenied('payments.errors.in_review');
        }

        return $this->openOrder($nomination, PaymentTransaction::PURPOSE_NOMINATION_FEE, (string) $nomination->fee_amount, $user, [
            'election_id' => $nomination->election_id,
            'election_position_id' => $nomination->election_position_id,
        ]);
    }

    /**
     * Reuse a fresh open order, or close the stale one (after asking the
     * gateway) and create a new transaction + gateway order.
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws PaymentDenied
     */
    public function openOrder(Model $payable, string $purpose, string $amount, User $payer, array $metadata = []): PaymentTransaction
    {
        if (! $this->gateway->isConfigured()) {
            throw new PaymentDenied('payments.errors.unavailable');
        }

        $amount = Money::normalize($amount);
        if (Money::isZero($amount)) {
            throw new PaymentDenied('payments.errors.no_fee');
        }

        $open = $this->openTransactionFor($payable, $purpose);
        if ($open !== null) {
            if ($open->gateway_order_id !== null && $open->status === PaymentStatus::Created
                && $open->expires_at !== null && $open->expires_at->isFuture() && Money::equals((string) $open->amount, $amount)) {
                return $open;
            }

            $this->reconcile($open);
            $open->refresh();

            if (in_array($open->status, self::SETTLED, true)) {
                throw new PaymentDenied('payments.errors.already_paid');
            }

            if (in_array($open->status, self::OPEN, true)) {
                if ($open->status === PaymentStatus::Pending) {
                    throw new PaymentDenied('payments.errors.in_progress');
                }
                $this->expire($open, 'replaced');
            }
        }

        try {
            $transaction = DB::transaction(function () use ($payable, $purpose, $amount, $payer, $metadata): PaymentTransaction {
                $transaction = (new PaymentTransaction)->forceFill([
                    'reference' => 'PAY-'.RandomCode::crockford(16),
                    'payable_type' => $payable->getMorphClass(),
                    'payable_id' => $payable->getKey(),
                    'purpose' => $purpose,
                    'user_id' => $payer->getKey(),
                    'amount' => $amount,
                    'currency' => (string) config('eams.currency', 'INR'),
                    'status' => PaymentStatus::Created,
                    'gateway' => $this->gateway->name(),
                    'idempotency_key' => (string) Str::uuid(),
                    'expires_at' => now()->addMinutes(max(1, (int) config('payments.order_expiry_minutes', 30))),
                    'metadata' => $metadata === [] ? null : $metadata,
                ]);
                $transaction->save();

                return $transaction;
            });
        } catch (UniqueConstraintViolationException) {
            // A parallel request opened an order for the same payable first.
            throw new PaymentDenied('payments.errors.in_progress');
        }

        try {
            $order = $this->gateway->createOrder($transaction->reference, Money::toMinorUnits($amount), $transaction->currency, [
                'reference' => $transaction->reference,
                'purpose' => $purpose,
            ]);
        } catch (GatewayUnavailable $e) {
            $transaction->forceFill([
                'status' => PaymentStatus::Failed,
                'failed_at' => now(),
                'failure_code' => 'order_not_created',
                'failure_reason' => mb_substr($e->getMessage(), 0, 500),
            ])->save();

            throw new PaymentDenied('payments.errors.gateway_unavailable');
        }

        $transaction->forceFill(['gateway_order_id' => $order->id, 'attempts' => $transaction->attempts + 1])->save();

        return $transaction;
    }

    /**
     * Browser checkout options for an open order (no secrets).
     *
     * @return array<string, mixed>
     */
    public function checkoutOptions(PaymentTransaction $transaction): array
    {
        $user = $transaction->user;

        return $this->gateway->checkoutOptions((string) $transaction->gateway_order_id, Money::toMinorUnits((string) $transaction->amount), $transaction->currency, [
            'reference' => $transaction->reference,
            'merchant_name' => (string) config('eams.organization.name_en'),
            'description' => __('payments.purposes.'.$transaction->purpose),
            'payer_name' => ReceiptService::payerName($transaction),
            'payer_email' => $user?->email,
            'payer_mobile' => $user?->mobile,
        ]);
    }

    // ------------------------------------------------------------------
    // Confirmation: callback, webhook, reconciliation
    // ------------------------------------------------------------------

    /**
     * Checkout callback from the member's browser. The signature proves the
     * ids came from the gateway; the payment itself is then confirmed with
     * the gateway API before anything is marked paid.
     *
     * @return string paid | pending | failed | invalid
     */
    public function handleCallback(PaymentTransaction $transaction, User $user, string $orderId, string $paymentId, string $signature): string
    {
        if ($transaction->user_id !== $user->getKey()) {
            throw new PaymentDenied('payments.errors.not_yours');
        }

        $valid = $transaction->gateway_order_id !== null
            && hash_equals($transaction->gateway_order_id, $orderId)
            && $this->gateway->verifyCheckoutSignature($orderId, $paymentId, $signature);

        if (! $valid) {
            Log::channel('security')->warning('Payment callback with an invalid signature.', ['reference' => $transaction->reference]);
            $this->flag($transaction, 'invalid_callback_signature');

            return 'invalid';
        }

        try {
            $payment = $this->gateway->fetchPayment($paymentId);
        } catch (GatewayUnavailable) {
            // Signature fine but the gateway cannot confirm right now: the
            // webhook or the reconciliation job finishes it.
            $this->markPending($transaction);

            return 'pending';
        }

        $this->apply($transaction, $payment, 'callback');

        return match ($transaction->fresh()->status) {
            PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded => 'paid',
            PaymentStatus::Failed, PaymentStatus::Expired => 'failed',
            default => 'pending',
        };
    }

    /**
     * Gateway webhook. Returns the HTTP status to answer with.
     */
    public function handleWebhook(string $rawBody, ?string $signature, ?string $eventId): int
    {
        if (! $this->gateway->verifyWebhookSignature($rawBody, (string) $signature)) {
            (new PaymentWebhook)->forceFill([
                'gateway' => $this->gateway->name(),
                'gateway_event_id' => null,
                'event_type' => 'invalid_signature',
                'signature_valid' => false,
                'payload' => ['rejected' => true],   // unauthenticated content is not stored
                'received_at' => now(),
            ])->save();
            Log::channel('security')->warning('Payment webhook with an invalid signature.', ['gateway' => $this->gateway->name()]);

            return 400;
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return 400;
        }

        $eventId = filled($eventId) ? mb_substr((string) $eventId, 0, 150) : 'sha256:'.hash('sha256', $rawBody);
        $eventType = mb_substr((string) ($payload['event'] ?? 'unknown'), 0, 100);

        try {
            return DB::transaction(function () use ($payload, $eventId, $eventType): int {
                if (PaymentWebhook::query()->where('gateway_event_id', $eventId)->exists()) {
                    return 200; // duplicate delivery — already processed
                }

                $webhook = (new PaymentWebhook)->forceFill([
                    'gateway' => $this->gateway->name(),
                    'gateway_event_id' => $eventId,
                    'event_type' => $eventType,
                    'signature_valid' => true,
                    'payload' => $payload,
                    'received_at' => now(),
                ]);
                $webhook->save();

                $transaction = null;

                $payment = $this->gateway->paymentFromWebhook($payload);
                if ($payment !== null && $payment->orderId !== null) {
                    $transaction = $this->transactionForOrder($payment->orderId);
                    if ($transaction !== null) {
                        $this->apply($transaction, $payment, 'webhook');
                    }
                }

                $refundedPaymentId = $this->gateway->refundedPaymentIdFromWebhook($payload);
                if ($refundedPaymentId !== null) {
                    $transaction = PaymentTransaction::query()->where('gateway', $this->gateway->name())
                        ->where('gateway_payment_id', $refundedPaymentId)->first();
                    if ($transaction !== null) {
                        $this->flag($transaction, 'gateway_refund', ['event' => $eventType]);
                    }
                }

                $webhook->forceFill(['payment_transaction_id' => $transaction?->getKey(), 'processed_at' => now()])->save();

                return 200;
            }, Sequence::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            return 200; // the same event arrived twice at the same time
        }
    }

    /**
     * Ask the gateway about one order and apply what it reports; close the
     * order when it has expired without a capture.
     *
     * @return string updated | unavailable | unchanged
     */
    public function reconcile(PaymentTransaction $transaction): string
    {
        if ($transaction->gateway_order_id === null) {
            if (in_array($transaction->status, self::OPEN, true) && $transaction->expires_at?->isPast()) {
                $this->expire($transaction, 'expired');

                return 'updated';
            }

            return 'unchanged';
        }

        try {
            $payments = $this->gateway->fetchOrderPayments($transaction->gateway_order_id);
        } catch (GatewayUnavailable) {
            return 'unavailable';
        }

        $before = $transaction->status;
        $rank = [GatewayPayment::CAPTURED => 0, GatewayPayment::REFUNDED => 1, GatewayPayment::AUTHORIZED => 2, GatewayPayment::FAILED => 3];
        usort($payments, fn (GatewayPayment $a, GatewayPayment $b) => ($rank[$a->status] ?? 9) <=> ($rank[$b->status] ?? 9));

        foreach ($payments as $payment) {
            $this->apply($transaction, $payment, 'reconcile');
        }

        $transaction->refresh();
        $authorized = array_filter($payments, fn (GatewayPayment $p) => $p->status === GatewayPayment::AUTHORIZED);
        if (in_array($transaction->status, self::OPEN, true) && $transaction->expires_at?->isPast() && $authorized === []) {
            $this->expire($transaction, 'expired');
        }

        $transaction->forceFill(['reconciled_at' => now()])->saveQuietly();

        return $transaction->fresh()->status === $before ? 'unchanged' : 'updated';
    }

    /**
     * The idempotent state machine for one reported gateway payment.
     */
    public function apply(PaymentTransaction $transaction, GatewayPayment $payment, string $source): void
    {
        $notify = null;

        DB::transaction(function () use ($transaction, $payment, $source, &$notify): void {
            $notify = null; // a retried attempt starts clean
            $tx = PaymentTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

            if ($payment->orderId === null || $tx->gateway_order_id === null || ! hash_equals($tx->gateway_order_id, $payment->orderId)) {
                $this->flagLocked($tx, 'order_mismatch', ['payment_id' => $payment->id, 'source' => $source]);

                return;
            }

            switch ($payment->status) {
                case GatewayPayment::CAPTURED:
                    $notify = $this->applyCapture($tx, $payment, $source);
                    break;

                case GatewayPayment::AUTHORIZED:
                    if ($tx->status === PaymentStatus::Created) {
                        $tx->forceFill(['status' => PaymentStatus::Pending])->save();
                    }
                    break;

                case GatewayPayment::FAILED:
                    if (in_array($tx->status, self::OPEN, true)) {
                        $tx->forceFill([
                            'status' => PaymentStatus::Failed,
                            'failed_at' => now(),
                            'failure_code' => $payment->errorCode ?? 'payment_failed',
                            'failure_reason' => $payment->errorDescription,
                        ])->save();
                        $notify = 'failed';
                    }
                    break;

                default:
                    break; // created / refunded: nothing to change here
            }
        }, Sequence::TRANSACTION_ATTEMPTS);

        if ($notify !== null) {
            $fresh = $transaction->fresh(['user', 'receipt']);
            DB::afterCommit(function () use ($fresh, $notify): void {
                $fresh?->user?->notify($notify === 'paid' ? new PaymentSucceeded($fresh) : new PaymentFailed($fresh));
            });
        }
    }

    /**
     * @return 'paid'|null notification to send
     */
    private function applyCapture(PaymentTransaction $tx, GatewayPayment $payment, string $source): ?string
    {
        // Amount and currency must match what the server asked for.
        if ($payment->amountMinor !== Money::toMinorUnits((string) $tx->amount) || strtoupper($payment->currency) !== $tx->currency) {
            Log::channel('security')->warning('Captured payment does not match the order amount / currency.', ['reference' => $tx->reference]);
            $this->flagLocked($tx, 'amount_mismatch', [
                'payment_id' => $payment->id, 'amount_minor' => $payment->amountMinor, 'currency' => $payment->currency, 'source' => $source,
            ]);
            if (in_array($tx->status, self::OPEN, true)) {
                $tx->forceFill(['status' => PaymentStatus::Failed, 'failed_at' => now(), 'failure_code' => 'amount_mismatch'])->save();
            }

            return null;
        }

        if (in_array($tx->status, self::SETTLED, true)) {
            if ($tx->gateway_payment_id !== $payment->id) {
                $this->flagLocked($tx, 'extra_capture', ['payment_id' => $payment->id, 'source' => $source]);
            }

            return null; // already recorded — idempotent
        }

        $late = in_array($tx->status, [PaymentStatus::Expired, PaymentStatus::Failed], true);

        // Serialize captures for the same payable, then look for another
        // payment that already covers exactly the same thing.
        $handler = $this->handlerFor($tx);
        $handler?->lockPayable($tx);
        $duplicate = PaymentTransaction::query()
            ->where('payable_type', $tx->payable_type)
            ->where('payable_id', $tx->payable_id)
            ->where('purpose', $tx->purpose)
            ->whereIn('status', self::SETTLED)
            ->whereKeyNot($tx->getKey())
            ->get()
            ->contains(fn (PaymentTransaction $other) => $handler === null || $handler->paysForTheSame($tx, $other));

        $tx->forceFill([
            'status' => PaymentStatus::Paid,
            'gateway_payment_id' => $payment->id,
            'paid_at' => now(),
            'signature_verified_at' => $tx->signature_verified_at ?? now(),
        ])->save();

        if ($late) {
            $this->flagLocked($tx, 'late_capture', ['source' => $source], review: false);
        }
        if ($duplicate) {
            // Paid twice for the same thing: keep the record, flag a refund review (BD-11).
            $this->flagLocked($tx, 'duplicate_capture', ['payment_id' => $payment->id, 'source' => $source]);
        }

        $this->receipts->issue($tx);

        if (! $duplicate) {
            $problem = $handler?->onPaid($tx);
            if ($problem !== null) {
                $this->flagLocked($tx, $problem, ['payment_id' => $payment->id, 'source' => $source]);
            }
        }

        return 'paid';
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public function expire(PaymentTransaction $transaction, string $code): void
    {
        DB::transaction(function () use ($transaction, $code): void {
            $tx = PaymentTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            if (in_array($tx->status, self::OPEN, true)) {
                $tx->forceFill(['status' => PaymentStatus::Expired, 'failure_code' => $code])->save();
            }
        });
    }

    public function openTransactionFor(Model $payable, string $purpose): ?PaymentTransaction
    {
        return PaymentTransaction::query()
            ->where('payable_type', $payable->getMorphClass())
            ->where('payable_id', $payable->getKey())
            ->where('purpose', $purpose)
            ->whereIn('status', self::OPEN)
            ->latest('id')
            ->first();
    }

    private function transactionForOrder(string $orderId): ?PaymentTransaction
    {
        return PaymentTransaction::query()->where('gateway', $this->gateway->name())->where('gateway_order_id', $orderId)->first();
    }

    private function markPending(PaymentTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            $tx = PaymentTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            if ($tx->status === PaymentStatus::Created) {
                $tx->forceFill(['status' => PaymentStatus::Pending, 'signature_verified_at' => now()])->save();
            }
        });
    }

    private function handlerFor(PaymentTransaction $transaction): ?PaymentPurposeHandler
    {
        return match ($transaction->purpose) {
            PaymentTransaction::PURPOSE_REGISTRATION_FEE => $this->registrationFee,
            PaymentTransaction::PURPOSE_RENEWAL_FEE => $this->renewalFee,
            PaymentTransaction::PURPOSE_NOMINATION_FEE => $this->nominationFee,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function flag(PaymentTransaction $transaction, string $reason, array $details = [], bool $review = true): void
    {
        DB::transaction(function () use ($transaction, $reason, $details, $review): void {
            $tx = PaymentTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            $this->flagLocked($tx, $reason, $details, $review);
        });
    }

    /**
     * Record a reason for attention in the (hidden) metadata. review = true
     * puts the payment on the administrators' "needs review" list.
     *
     * @param  array<string, mixed>  $details
     */
    private function flagLocked(PaymentTransaction $tx, string $reason, array $details = [], bool $review = true): void
    {
        $metadata = $tx->metadata ?? [];
        $metadata['flags'] ??= [];
        $metadata['flags'][] = ['reason' => $reason, 'at' => now()->toIso8601String()] + $details;
        $metadata['flags'] = array_slice($metadata['flags'], -20);
        if ($review) {
            $metadata['review_required'] = true;
        }

        $tx->forceFill(['metadata' => $metadata])->save();
    }
}
