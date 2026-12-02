<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\MembershipPlan;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Support\DateTimeDisplay;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Membership renewal (SRS §5, §7; C-12).
 *
 * The renewal window is a business decision (BD-05): renewal stays CLOSED
 * until both limits are configured. A renewal always belongs to one existing
 * membership period and its plan; the fee is the plan's renewal fee when the
 * order is created.
 *
 * Interim date rule (BD-47): renewed before the last valid day → the new
 * period starts the day after it; renewed later → it starts on that day.
 */
final class RenewalService
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const NOT_MEMBER = 'not_member';

    public const NO_EXPIRY = 'no_expiry';

    public const TOO_EARLY = 'too_early';

    public const TOO_LATE = 'too_late';

    public const PLAN_UNAVAILABLE = 'plan_unavailable';

    public function __construct(
        private readonly MembershipStatusMachine $status,
        private readonly CardService $cards,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The member's latest period (still running or already expired).
     */
    public function currentPeriod(Member $member): ?MemberMembership
    {
        return $member->memberships()->whereIn('status', ['active', 'expired'])->latest('id')->first();
    }

    public function state(Member $member, ?MemberMembership $period = null): string
    {
        $period ??= $this->currentPeriod($member);
        [$opens, $closes] = self::window();

        if (! in_array($member->status, [MembershipStatus::Approved, MembershipStatus::Expired], true) || $period === null) {
            return self::NOT_MEMBER;
        }
        if ($period->expires_on === null) {
            return self::NO_EXPIRY;
        }
        if ($opens === null || $closes === null) {
            return self::CLOSED;
        }
        if (! $period->membershipPlan?->is_active) {
            return self::PLAN_UNAVAILABLE;
        }

        $today = self::today();
        $expires = CarbonImmutable::parse($period->expires_on->toDateString());

        // A period that has not begun yet cannot be renewed again (no stacking).
        if ($period->starts_on->toDateString() > $today->toDateString()) {
            return self::TOO_EARLY;
        }

        return match (true) {
            $today->toDateString() < $expires->subDays($opens)->toDateString() => self::TOO_EARLY,
            $today->toDateString() > $expires->addDays($closes)->toDateString() => self::TOO_LATE,
            default => self::OPEN,
        };
    }

    /**
     * Renew without a payment, only when the plan's renewal fee is zero.
     *
     * @throws AdminActionDenied
     */
    public function renewFree(Member $member, User $user): MemberMembership
    {
        return DB::transaction(function () use ($member, $user): MemberMembership {
            $locked = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $period = $this->currentPeriod($locked);

            if ($locked->user_id !== $user->getKey() || $period === null || $this->state($locked, $period) !== self::OPEN) {
                throw new AdminActionDenied('members.renewal.errors.not_open');
            }

            if ($period->membershipPlan->requiresPayment(MembershipPlan::PURPOSE_RENEWAL)) {
                throw new AdminActionDenied('members.renewal.errors.fee_due');
            }

            return $this->renew($locked, $period, '0.00', null, $user);
        });
    }

    /**
     * Apply a confirmed renewal. The caller holds the member row lock.
     */
    public function renew(Member $locked, MemberMembership $period, string $feePaid, ?PaymentTransaction $payment, ?User $by): MemberMembership
    {
        $plan = $period->membershipPlan;
        $today = self::today();
        $expires = $period->expires_on === null ? null : CarbonImmutable::parse($period->expires_on->toDateString());
        $starts = $expires !== null && $today->toDateString() <= $expires->toDateString() ? $expires->addDay() : $today;

        $renewed = (new MemberMembership)->forceFill(array_replace($plan->snapshot(), [
            'member_id' => $locked->getKey(),
            'period_type' => 'renewal',
            'starts_on' => $starts->toDateString(),
            'expires_on' => VerificationService::expiryDate($starts, $plan->validity_months)?->toDateString(),
            'status' => 'active',
            'renewal_fee' => Money::normalize($feePaid), // what was charged
            'approved_by_user_id' => null,
        ]));
        $renewed->save();

        $period->forceFill(['status' => 'superseded'])->save();

        if ($payment !== null) {
            (new MembershipPayment)->forceFill([
                'member_id' => $locked->getKey(),
                'member_membership_id' => $renewed->getKey(),
                'payment_transaction_id' => $payment->getKey(),
                'purpose' => $payment->purpose,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
            ])->save();
        }

        if ($locked->status === MembershipStatus::Expired) {
            $this->status->transition($locked, MembershipStatus::Approved, $by, null, ['renewal' => $renewed->getKey()]);
        }

        $this->audit->record('members', 'membership.renewed', $locked,
            old: ['expires_on' => $period->expires_on?->toDateString()],
            new: ['starts_on' => $renewed->starts_on->toDateString(), 'expires_on' => $renewed->expires_on?->toDateString(), 'fee' => $renewed->renewal_fee, 'payment_reference' => $payment?->reference],
            actor: $by);

        // Roadmap Phase 9: the card is regenerated after a renewal.
        $this->cards->issue($locked, $renewed, $by);

        return $renewed;
    }

    /**
     * @return array{0: ?int, 1: ?int} days before / after the last valid day
     */
    public static function window(): array
    {
        $value = fn (string $key): ?int => is_int(config("eams.membership.renewal.{$key}")) && config("eams.membership.renewal.{$key}") >= 0
            ? config("eams.membership.renewal.{$key}") : null;

        return [$value('opens_days_before'), $value('closes_days_after')];
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(DateTimeDisplay::timezone())->toDateString());
    }
}
