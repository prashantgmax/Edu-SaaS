<?php

namespace App\Services\Voters;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Support\Elections\ElectionRules;
use App\Support\Elections\VoterRules;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * May this member vote under these rules (SRS §10)? Pure: everything it needs
 * is given or loaded (memberships.payments.paymentTransaction).
 *
 * Interim readings, see SRS_CLARIFICATIONS §E: Approved both on the cut-off
 * and now (BD-59); the duration counts from the first day of the first period
 * (BD-60); a refunded fee does not count.
 */
final class VoterEligibilityCheck
{
    public const SUSPENDED = 'suspended';

    public const EXPIRED = 'expired';

    public const NOT_APPROVED = 'not_approved';

    public const NOT_MEMBER_ON_CUTOFF = 'not_member_on_cutoff';

    public const DURATION_TOO_SHORT = 'duration_too_short';

    public const VALIDITY_ENDED = 'validity_ended';

    public const FEE_NOT_PAID = 'fee_not_paid';

    public const CANDIDATE = 'candidate';

    /** Set by an authorized amendment, never by the rules. */
    public const AMENDMENT = 'amendment';

    public const REASONS = [
        self::SUSPENDED, self::EXPIRED, self::NOT_APPROVED, self::NOT_MEMBER_ON_CUTOFF, self::DURATION_TOO_SHORT,
        self::VALIDITY_ENDED, self::FEE_NOT_PAID, self::CANDIDATE, self::AMENDMENT,
    ];

    /**
     * @return string|null why the member may not vote; null = eligible
     */
    public static function exclusionReason(Member $member, VoterRules $rules, ?MembershipStatus $statusOnCutoff, bool $isCandidate): ?string
    {
        if ($member->status !== MembershipStatus::Approved) {
            return match ($member->status) {
                MembershipStatus::Suspended => self::SUSPENDED,
                MembershipStatus::Expired => self::EXPIRED,
                default => self::NOT_APPROVED,
            };
        }

        $day = $rules->cutoffDate();
        $periods = $member->memberships->sortBy('id')->values();
        $since = $periods->map(fn (MemberMembership $p): string => $p->starts_on->toDateString())->min();
        if ($statusOnCutoff !== MembershipStatus::Approved || $since === null || $since > $day) {
            return self::NOT_MEMBER_ON_CUTOFF;
        }
        if (CarbonImmutable::parse($since)->addMonthsNoOverflow($rules->minMonths)->toDateString() > $day) {
            return self::DURATION_TOO_SHORT;
        }

        $started = $periods->filter(fn (MemberMembership $p): bool => $p->starts_on->toDateString() <= $day);
        $current = $started->filter(fn (MemberMembership $p): bool => $p->expires_on === null || $p->expires_on->toDateString() >= $day)->last();
        if ($current === null && $rules->validityRequired) {
            return self::VALIDITY_ENDED;
        }

        $charged = $rules->feeCheck === ElectionRules::FEE_REGISTRATION
            ? $periods->first(fn (MemberMembership $p): bool => $p->period_type === 'initial')
            : ($current ?? $started->last());
        if ($charged === null || ! self::feePaid($charged)) {
            return self::FEE_NOT_PAID;
        }

        return $isCandidate && ! $rules->candidatesMayVote ? self::CANDIDATE : null;
    }

    /**
     * The fee that was charged for this period: none, or confirmed as paid.
     */
    private static function feePaid(MemberMembership $period): bool
    {
        $fee = (string) ($period->period_type === 'renewal' ? $period->renewal_fee : $period->registration_fee);

        return Money::isZero($fee)
            || $period->payments->contains(fn ($payment): bool => $payment->paymentTransaction?->status === PaymentStatus::Paid);
    }
}
