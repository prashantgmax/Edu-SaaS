<?php

namespace App\Enums;

use App\Enums\Concerns\HasTranslatedLabel;

/**
 * Election lifecycle — PROPOSED technical lifecycle from roadmap Phase 13,
 * derived from the SRS §8.1 schedule fields. Awaiting confirmation.
 *
 * Cancelled / Postponed are NOT defined in the SRS (BD-28) and are
 * intentionally absent.
 */
enum ElectionStatus: string
{
    use HasTranslatedLabel;

    case Draft = 'draft';
    case Published = 'published';
    case NominationOpen = 'nomination_open';
    case NominationClosed = 'nomination_closed';
    case Scrutiny = 'scrutiny';
    case WithdrawalPeriod = 'withdrawal_period';
    case FinalCandidatesPublished = 'final_candidates_published';
    case VotingOpen = 'voting_open';
    case VotingClosed = 'voting_closed';
    case Counting = 'counting';
    case ResultPendingApproval = 'result_pending_approval';
    case ResultPublished = 'result_published';
    case Archived = 'archived';

    /**
     * At this point of the lifecycle or later.
     */
    public function reached(self $point): bool
    {
        return array_search($this, self::cases(), true) >= array_search($point, self::cases(), true);
    }

    public static function translationGroup(): string
    {
        return 'election_status';
    }
}
