<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MemberMembership;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Marks memberships Expired after their validity ends (SRS §4.3, C-12).
 *
 * OFF until the organization confirms the rules (BD-05): it needs both the
 * switch and an explicit number of grace days. Only Approved members are
 * touched; suspended members keep their status.
 */
final class MembershipExpiryService
{
    public function __construct(private readonly MembershipStatusMachine $status, private readonly AuditLogger $audit) {}

    public static function isEnabled(): bool
    {
        $grace = config('eams.membership.expiry.grace_days');

        return config('eams.membership.expiry.enabled') === true && is_int($grace) && $grace >= 0;
    }

    /**
     * @return int number of memberships expired
     */
    public function run(): int
    {
        if (! self::isEnabled()) {
            return 0;
        }

        $lastDay = RenewalService::today()->subDays((int) config('eams.membership.expiry.grace_days'))->toDateString();
        $expired = 0;

        MemberMembership::query()
            ->where('status', 'active')
            ->whereNotNull('expires_on')
            ->where('expires_on', '<', $lastDay)
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use ($lastDay, &$expired): void {
                $expired += (int) $this->expire($id, $lastDay);
            });

        return $expired;
    }

    private function expire(int $periodId, string $lastDay): bool
    {
        return DB::transaction(function () use ($periodId, $lastDay): bool {
            $memberId = MemberMembership::query()->whereKey($periodId)->value('member_id');
            $member = Member::query()->whereKey($memberId)->lockForUpdate()->first();
            $period = MemberMembership::query()->whereKey($periodId)->lockForUpdate()->first();

            // Re-check under the lock: it may have been renewed meanwhile.
            if ($member === null || $period === null || $period->status !== 'active'
                || $period->expires_on->toDateString() >= $lastDay
                || $member->status !== MembershipStatus::Approved) {
                return false;
            }

            $period->forceFill(['status' => 'expired'])->save();
            $this->status->transition($member, MembershipStatus::Expired, null, null, ['member_membership_id' => $period->getKey()]);
            $this->audit->record('members', 'membership.expired', $member,
                old: ['status' => MembershipStatus::Approved->value],
                new: ['status' => MembershipStatus::Expired->value, 'expires_on' => $period->expires_on->toDateString()]);

            return true;
        });
    }
}
