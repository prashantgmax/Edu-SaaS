<?php

namespace App\Services\Payments\Handlers;

use App\Models\PaymentTransaction;

/**
 * Domain update after a payment is confirmed (roadmap Phase 7 flow:
 * application submitted / membership renewed / nomination fee paid).
 * Runs inside the transaction that marks the payment Paid; must be
 * idempotent.
 */
interface PaymentPurposeHandler
{
    /**
     * Lock the payable row, so captures for the same payable are serialized.
     */
    public function lockPayable(PaymentTransaction $transaction): void;

    /**
     * True when both transactions pay for exactly the same thing.
     */
    public function paysForTheSame(PaymentTransaction $a, PaymentTransaction $b): bool;

    /**
     * @return string|null a review flag (e.g. 'plan_changed') when the money
     *                     was received but could not be applied
     */
    public function onPaid(PaymentTransaction $transaction): ?string;
}
