<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Models\PaymentRefund;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Refund RECORDS (SRS §7 "Refund Records"; permission payments.refund_record).
 *
 * Whether refunds are executed through the gateway, and who is eligible,
 * are business decisions (BD-11): this application never calls the
 * gateway's refund API. An administrator records a refund that was made
 * (e.g. in the Razorpay dashboard), optionally with the gateway refund id.
 * Membership / nomination status is not changed by a refund record.
 */
final class RefundService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws PaymentDenied
     */
    public function record(PaymentTransaction $transaction, string $amount, string $reason, ?string $gatewayRefundId, User $actor): PaymentRefund
    {
        try {
            return DB::transaction(function () use ($transaction, $amount, $reason, $gatewayRefundId, $actor): PaymentRefund {
                $tx = PaymentTransaction::query()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();

                if (! in_array($tx->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded], true)) {
                    throw new PaymentDenied('payments.errors.not_refundable');
                }

                $amount = Money::normalize($amount);
                $alreadyRefunded = (string) PaymentRefund::query()->where('payment_transaction_id', $tx->getKey())->sum('amount');
                $remaining = bcsub(Money::normalize((string) $tx->amount), Money::normalize($alreadyRefunded === '' ? '0' : $alreadyRefunded), 2);

                if (Money::isZero($amount) || bccomp($amount, $remaining, 2) > 0) {
                    throw new PaymentDenied('payments.errors.refund_amount');
                }

                $refund = (new PaymentRefund)->forceFill([
                    'payment_transaction_id' => $tx->getKey(),
                    'amount' => $amount,
                    'currency' => $tx->currency,
                    'reason' => $reason,
                    'status' => 'recorded',
                    'gateway_refund_id' => $gatewayRefundId,
                    'recorded_by_user_id' => $actor->getKey(),
                ]);
                $refund->save();

                $fullyRefunded = bccomp($amount, $remaining, 2) === 0;
                $before = $tx->status;
                $tx->forceFill(['status' => $fullyRefunded ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded])->save();

                $this->audit->record('payments', 'refund.recorded', $tx,
                    old: ['status' => $before->value, 'refunded' => Money::normalize($alreadyRefunded === '' ? '0' : $alreadyRefunded)],
                    new: ['status' => $tx->status->value, 'refund_amount' => $amount, 'gateway_refund_id' => $gatewayRefundId, 'refund_id' => $refund->getKey()],
                    reason: $reason, actor: $actor);

                return $refund;
            });
        } catch (UniqueConstraintViolationException) {
            throw new PaymentDenied('payments.errors.refund_duplicate');
        }
    }

    public static function refundedTotal(PaymentTransaction $transaction): string
    {
        $sum = (string) PaymentRefund::query()->where('payment_transaction_id', $transaction->getKey())->sum('amount');

        return Money::normalize($sum === '' ? '0' : $sum);
    }
}
