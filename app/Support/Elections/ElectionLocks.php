<?php

namespace App\Support\Elections;

use App\Enums\ElectionStatus;
use App\Models\Election;

/**
 * Progressive locking (roadmap Phase 13): what can still be changed in which
 * status. The configured point is used, but never later than the roadmap's.
 */
final class ElectionLocks
{
    public const DETAILS = 'details';

    public const SCHEDULE = 'schedule';

    public const FEES = 'fees';

    public const POSITIONS = 'positions';

    public const CANDIDATE_RULES = 'candidate_rules';

    public const BALLOT_RULES = 'ballot_rules';

    public const VOTER_RULES = 'voter_rules';

    public const TIE_BREAKING = 'tie_breaking';

    /** Latest possible lock point of each part. */
    private const LATEST = [
        self::DETAILS => ElectionStatus::NominationOpen,
        self::SCHEDULE => ElectionStatus::Published,
        self::FEES => ElectionStatus::Published,
        self::POSITIONS => ElectionStatus::NominationOpen,
        self::CANDIDATE_RULES => ElectionStatus::NominationOpen,
        self::BALLOT_RULES => ElectionStatus::FinalCandidatesPublished,
        self::VOTER_RULES => ElectionStatus::VotingOpen,
        self::TIE_BREAKING => ElectionStatus::VotingOpen,
    ];

    public static function isLocked(Election $election, string $part): bool
    {
        return $election->status->reached(self::lockedFrom($part));
    }

    public static function lockedFrom(string $part): ElectionStatus
    {
        $latest = self::LATEST[$part];
        $configured = ElectionStatus::tryFrom((string) config("elections.locks.{$part}"));

        // Anything that is not a real, later-than-Draft status falls back to the safe value.
        return $configured !== null && $configured !== ElectionStatus::Draft && $latest->reached($configured) ? $configured : $latest;
    }
}
