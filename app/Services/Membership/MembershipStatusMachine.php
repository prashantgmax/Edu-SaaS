<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MembershipStatusHistory;
use App\Models\User;

/**
 * The only way a membership status changes (SRS §4.3). Allowed moves come
 * from config eams.membership.transitions (PROPOSED in the roadmap, awaiting
 * confirmation; nothing leaves "rejected" until BD-06 is decided). Every
 * change — and the creation of the Draft — is written to the append-only
 * membership_status_history.
 *
 * Callers hold the member row lock (SELECT ... FOR UPDATE) inside their
 * transaction.
 */
final class MembershipStatusMachine
{
    /**
     * @return list<MembershipStatus>
     */
    public static function allowedFrom(MembershipStatus $from): array
    {
        $targets = (array) config("eams.membership.transitions.{$from->value}", []);

        return array_values(array_filter(array_map(fn ($value) => MembershipStatus::tryFrom((string) $value), $targets)));
    }

    public static function canMove(MembershipStatus $from, MembershipStatus $to): bool
    {
        return in_array($to, self::allowedFrom($from), true);
    }

    /**
     * Record the creation of a Draft application (no previous status).
     */
    public function recordCreated(Member $member, ?User $by): void
    {
        $this->history($member, null, MembershipStatus::Draft, $by, null, []);
    }

    /**
     * A member brought in by the Excel import starts as Pending Verification
     * (BD-08, interim); there is no previous status.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function createImported(Member $member, User $by, array $metadata): void
    {
        $member->forceFill(['status' => MembershipStatus::PendingVerification, 'status_changed_at' => now()])->save();

        $this->history($member, null, MembershipStatus::PendingVerification, $by, null, $metadata);
    }

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws InvalidMembershipTransition
     */
    public function transition(Member $member, MembershipStatus $to, ?User $by, ?string $reason = null, array $metadata = []): void
    {
        $from = $member->status;

        if (! self::canMove($from, $to)) {
            throw new InvalidMembershipTransition($from, $to);
        }

        $member->forceFill(['status' => $to, 'status_changed_at' => now()])->save();

        $this->history($member, $from, $to, $by, $reason, $metadata);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function history(Member $member, ?MembershipStatus $from, MembershipStatus $to, ?User $by, ?string $reason, array $metadata): void
    {
        (new MembershipStatusHistory)->forceFill([
            'member_id' => $member->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by_user_id' => $by?->getKey(),
            'changed_at' => now(),
            'metadata' => $metadata === [] ? null : $metadata,
        ])->save();
    }
}
