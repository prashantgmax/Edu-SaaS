<?php

namespace App\Services\Payments\Handlers;

use App\Models\Election;
use App\Models\Nomination;
use App\Models\NominationPayment;
use App\Models\PaymentTransaction;
use App\Services\Nominations\NominationService;

/**
 * Nomination fee paid → the nomination becomes Submitted and gets its
 * Nomination ID. Money that comes too late (window closed, member no longer
 * eligible, already submitted) is recorded and flagged for review.
 *
 * In time = confirmed while the order was valid; orders are only created
 * inside the nomination window and live for minutes (BD-53, interim).
 */
final class NominationFeeHandler implements PaymentPurposeHandler
{
    public function __construct(private readonly NominationService $nominations) {}

    public function lockPayable(PaymentTransaction $transaction): void
    {
        // Lock order everywhere: election (shared), nomination, member.
        Election::query()->whereKey(Nomination::query()->whereKey($transaction->payable_id)->value('election_id'))->sharedLock()->first();
        Nomination::query()->whereKey($transaction->payable_id)->lockForUpdate()->first();
    }

    public function paysForTheSame(PaymentTransaction $a, PaymentTransaction $b): bool
    {
        // Only a payment that really submitted the nomination counts.
        return $a->payable_id === $b->payable_id
            && NominationPayment::query()->where('payment_transaction_id', $b->getKey())->exists();
    }

    public function onPaid(PaymentTransaction $transaction): ?string
    {
        $nomination = Nomination::query()->whereKey($transaction->payable_id)->lockForUpdate()->first();
        if ($nomination === null) {
            return 'payable_missing';
        }

        $problem = $this->nominations->confirmPayment($nomination, $transaction->expires_at === null || $transaction->expires_at->isFuture());
        if ($problem !== null) {
            return $problem;
        }

        (new NominationPayment)->forceFill([
            'nomination_id' => $nomination->getKey(),
            'payment_transaction_id' => $transaction->getKey(),
            'amount' => $transaction->amount,
            'currency' => $transaction->currency,
        ])->save();

        return null;
    }
}
