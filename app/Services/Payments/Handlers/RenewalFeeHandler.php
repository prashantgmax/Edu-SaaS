<?php

namespace App\Services\Payments\Handlers;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\PaymentTransaction;
use App\Services\Membership\RenewalService;

/**
 * Renewal fee paid → renew the period the order was created for. Money that
 * cannot be applied any more (already renewed, member suspended meanwhile,
 * another plan) is recorded and flagged for review, never applied elsewhere.
 */
final class RenewalFeeHandler implements PaymentPurposeHandler
{
    public function __construct(private readonly RenewalService $renewals) {}

    public function lockPayable(PaymentTransaction $transaction): void
    {
        $this->lockedMember($transaction);
    }

    public function paysForTheSame(PaymentTransaction $a, PaymentTransaction $b): bool
    {
        // One renewal per period — but only a payment that really renewed it
        // counts: money that was refunded without being applied does not.
        return $a->payable_id === $b->payable_id
            && MembershipPayment::query()->where('payment_transaction_id', $b->getKey())->exists();
    }

    public function onPaid(PaymentTransaction $transaction): ?string
    {
        $period = MemberMembership::query()->find($transaction->payable_id);
        $member = $this->lockedMember($transaction);
        if ($period === null || $member === null) {
            return 'payable_missing';
        }

        if ($this->renewals->currentPeriod($member)?->getKey() !== $period->getKey()) {
            return 'already_renewed';
        }

        if ((int) ($transaction->metadata['membership_plan_id'] ?? 0) !== $period->membership_plan_id) {
            return 'plan_changed';
        }

        if (! in_array($member->status, [MembershipStatus::Approved, MembershipStatus::Expired], true)) {
            return 'member_not_renewable';
        }

        $this->renewals->renew($member, $period, (string) $transaction->amount, $transaction, $transaction->user);

        return null;
    }

    private function lockedMember(PaymentTransaction $transaction): ?Member
    {
        $memberId = MemberMembership::query()->whereKey($transaction->payable_id)->value('member_id');

        return $memberId === null ? null : Member::query()->whereKey($memberId)->lockForUpdate()->first();
    }
}
