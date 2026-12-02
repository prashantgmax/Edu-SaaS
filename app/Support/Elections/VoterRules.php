<?php

namespace App\Support\Elections;

use App\Models\Election;
use App\Support\DateTimeDisplay;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * The voter eligibility rules of one election (SRS §10, BD-19, C-19). Every
 * value is decided per election; without all of them no list can be made.
 */
final class VoterRules
{
    /** Without a decided value there is no voter list. */
    public const REQUIRED = [
        ElectionRules::VOTER_CUTOFF_AT, ElectionRules::VOTER_MIN_MEMBERSHIP_MONTHS,
        ElectionRules::VOTER_VALIDITY_REQUIRED, ElectionRules::VOTER_FEE_CHECK,
    ];

    private function __construct(
        public readonly CarbonImmutable $cutoff,
        public readonly int $minMonths,
        public readonly bool $validityRequired,
        public readonly string $feeCheck,
        public readonly bool $candidatesMayVote,
    ) {}

    /**
     * @return list<string> rule keys that are not decided
     */
    public static function missing(Election $election): array
    {
        return array_values(array_filter(self::REQUIRED, fn (string $key): bool => ElectionRules::value($election, $key) === null));
    }

    public static function of(Election $election): self
    {
        if (self::missing($election) !== []) {
            throw new LogicException('The voter rules of this election are not decided.');
        }

        return self::fromArray(array_combine(
            [...self::REQUIRED, ElectionRules::CANDIDATES_MAY_VOTE],
            array_map(fn (string $key): mixed => ElectionRules::value($election, $key), [...self::REQUIRED, ElectionRules::CANDIDATES_MAY_VOTE]),
        ));
    }

    /**
     * @param  array<string, mixed>  $values  as kept in voter_list_versions.rules_snapshot
     */
    public static function fromArray(array $values): self
    {
        return new self(
            CarbonImmutable::parse((string) $values[ElectionRules::VOTER_CUTOFF_AT])->utc(),
            (int) $values[ElectionRules::VOTER_MIN_MEMBERSHIP_MONTHS],
            (bool) $values[ElectionRules::VOTER_VALIDITY_REQUIRED],
            (string) $values[ElectionRules::VOTER_FEE_CHECK],
            (bool) $values[ElectionRules::CANDIDATES_MAY_VOTE],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            ElectionRules::CANDIDATES_MAY_VOTE => $this->candidatesMayVote,
            ElectionRules::VOTER_CUTOFF_AT => $this->cutoff->toIso8601ZuluString(),
            ElectionRules::VOTER_FEE_CHECK => $this->feeCheck,
            ElectionRules::VOTER_MIN_MEMBERSHIP_MONTHS => $this->minMonths,
            ElectionRules::VOTER_VALIDITY_REQUIRED => $this->validityRequired,
        ];
    }

    /**
     * Calendar day of the cut-off in India (membership periods are days).
     */
    public function cutoffDate(): string
    {
        return DateTimeDisplay::toDisplay($this->cutoff)->toDateString();
    }
}
