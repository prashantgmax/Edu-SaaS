<?php

namespace App\Services\Nominations;

use App\Enums\NominationStatus;
use App\Models\Nomination;
use App\Models\NominationStatusHistory;
use App\Models\User;

/**
 * The only way a nomination changes status (SRS §9.3: exactly six statuses).
 * Every change is written to the append-only nomination_status_history.
 * Decisions are final (BD-55); a withdrawal ends the nomination.
 *
 * Callers hold the nomination row lock inside their transaction.
 */
final class NominationStatusMachine
{
    private const TRANSITIONS = [
        'payment_pending' => [NominationStatus::Submitted, NominationStatus::Withdrawn],
        'submitted' => [NominationStatus::UnderReview, NominationStatus::Withdrawn],
        'under_review' => [NominationStatus::Approved, NominationStatus::Rejected, NominationStatus::Withdrawn],
        'approved' => [NominationStatus::Withdrawn],
    ];

    public static function canMove(NominationStatus $from, NominationStatus $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value] ?? [], true);
    }

    /**
     * First status of a new nomination: Submitted, or Payment Pending when a
     * fee is due.
     */
    public function create(Nomination $nomination, NominationStatus $status, User $by): void
    {
        if (! in_array($status, [NominationStatus::Submitted, NominationStatus::PaymentPending], true) || $nomination->exists) {
            throw new InvalidNominationTransition($status, $status);
        }

        $nomination->forceFill(['status' => $status])->save();
        $this->history($nomination, null, $status, $by, null, []);
    }

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws InvalidNominationTransition
     */
    public function transition(Nomination $locked, NominationStatus $to, ?User $by, ?string $reason = null, array $metadata = []): void
    {
        $from = $locked->status;
        if (! self::canMove($from, $to)) {
            throw new InvalidNominationTransition($from, $to);
        }

        $locked->forceFill(['status' => $to])->save();
        $this->history($locked, $from, $to, $by, $reason, $metadata);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function history(Nomination $nomination, ?NominationStatus $from, NominationStatus $to, ?User $by, ?string $reason, array $metadata): void
    {
        (new NominationStatusHistory)->forceFill([
            'nomination_id' => $nomination->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by_user_id' => $by?->getKey(),
            'changed_at' => now(),
            'metadata' => $metadata === [] ? null : $metadata,
        ])->save();
    }
}
