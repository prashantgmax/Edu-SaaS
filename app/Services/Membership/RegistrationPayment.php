<?php

namespace App\Services\Membership;

use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PaymentTransaction;

/**
 * Registration fee gate (SRS §4.2 "Fee लागू होने पर Payment"): a paid plan
 * can be submitted only after a payment is confirmed. Payments become Paid
 * only after server-side verification (Phase 7) — never from the browser.
 *
 * A payment counts ONLY for the plan it was made for: the plan id is fixed on
 * the transaction when the order is created. The plan is locked while a
 * payment is open or paid, but an expired order can still be captured late,
 * after the applicant chose another plan — that money is recorded and flagged
 * for review, and never pays for the other plan.
 */
final class RegistrationPayment
{
    public const NOT_REQUIRED = 'not_required';

    public const REQUIRED = 'required';

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public static function status(Member $member): string
    {
        $plan = $member->membershipPlan;
        if ($plan === null) {
            return self::REQUIRED;
        }

        if (! $plan->requiresPayment(MembershipPlan::PURPOSE_REGISTRATION)) {
            return self::NOT_REQUIRED;
        }

        if (self::paidTransaction($member) !== null) {
            return self::PAID;
        }

        if ($member->registrationPayments()->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])->exists()) {
            return self::PENDING;
        }

        return self::REQUIRED;
    }

    public static function isSatisfied(Member $member): bool
    {
        return in_array(self::status($member), [self::NOT_REQUIRED, self::PAID], true);
    }

    /**
     * The confirmed payment for the CURRENTLY selected plan, if any.
     */
    public static function paidTransaction(Member $member): ?PaymentTransaction
    {
        return $member->registrationPayments()
            ->where('status', PaymentStatus::Paid)
            ->orderBy('id')
            ->get()
            ->first(fn (PaymentTransaction $tx) => self::isForPlan($tx, $member->membership_plan_id));
    }

    public static function isForPlan(PaymentTransaction $transaction, ?int $planId): bool
    {
        $paidFor = $transaction->metadata['membership_plan_id'] ?? null;

        return $planId !== null && $paidFor !== null && (int) $paidFor === $planId;
    }

    /**
     * True when a payment is open, or paid for the selected plan — the plan
     * is then fixed.
     */
    public static function locksPlan(Member $member): bool
    {
        return $member->registrationPayments()
            ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])
            ->exists()
            || self::paidTransaction($member) !== null;
    }
}
