<?php

namespace App\Services\Payments\Handlers;

use App\Models\Member;
use App\Models\MembershipPayment;
use App\Models\PaymentTransaction;
use App\Services\Membership\ApplicationDenied;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationPayment;

/**
 * Registration fee paid → link it to the application (membership_payments)
 * and submit the application (roadmap: "Draft → Submitted, payment complete
 * if fee applies"). If something else is still missing the application stays
 * a Draft and the member submits it later.
 */
final class RegistrationFeeHandler implements PaymentPurposeHandler
{
    public function __construct(private readonly MembershipApplicationService $applications) {}

    public function lockPayable(PaymentTransaction $transaction): void
    {
        Member::query()->whereKey($transaction->payable_id)->lockForUpdate()->first();
    }

    public function paysForTheSame(PaymentTransaction $a, PaymentTransaction $b): bool
    {
        return ($a->metadata['membership_plan_id'] ?? null) === ($b->metadata['membership_plan_id'] ?? null);
    }

    public function onPaid(PaymentTransaction $transaction): ?string
    {
        $member = Member::query()->whereKey($transaction->payable_id)->first();
        if ($member === null) {
            return 'payable_missing';
        }

        // A late capture after the applicant switched plans: record the money,
        // never apply it to a plan it was not paid for.
        if (! RegistrationPayment::isForPlan($transaction, $member->membership_plan_id)) {
            return 'plan_changed';
        }

        if (! MembershipPayment::query()->where('payment_transaction_id', $transaction->getKey())->exists()) {
            (new MembershipPayment)->forceFill([
                'member_id' => $member->getKey(),
                'payment_transaction_id' => $transaction->getKey(),
                'purpose' => $transaction->purpose,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
            ])->save();
        }

        $user = $member->user;
        if ($user === null || ! $member->isDraft()) {
            return null;
        }

        try {
            $this->applications->submit($member, $user);
        } catch (ApplicationDenied) {
            // Still incomplete: the member submits once the rest is done.
        }

        return null;
    }
}
