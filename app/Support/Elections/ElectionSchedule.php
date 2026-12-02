<?php

namespace App\Support\Elections;

use App\Models\Election;
use DateTimeInterface;

/**
 * The SRS §8.1 schedule and its order, derived from the field meanings
 * (roadmap Phase 13, to be confirmed):
 *
 *   Nomination Start < Nomination End ≤ Scrutiny ≤ Withdrawal
 *     ≤ Final Candidates < Voting Start < Voting End ≤ Result
 *
 * A window includes its start and excludes its end.
 */
final class ElectionSchedule
{
    /** Field => must it be strictly later than the field before it? */
    public const FIELDS = [
        'nomination_starts_at' => false,
        'nomination_ends_at' => true,
        'scrutiny_at' => false,
        'withdrawal_ends_at' => false,
        'final_candidates_at' => false,
        'voting_starts_at' => true,
        'voting_ends_at' => true,
        'result_at' => false,
    ];

    /**
     * Fields whose date is too early. Dates that are not filled yet are
     * skipped, so a Draft can be filled step by step.
     *
     * @param  array<string, ?DateTimeInterface>  $dates
     * @return array<string, string> field => the earlier field it conflicts with
     */
    public static function problems(array $dates): array
    {
        $problems = [];
        $last = null;
        $strict = false;

        foreach (self::FIELDS as $field => $mustBeLater) {
            $strict = $strict || $mustBeLater;
            $date = $dates[$field] ?? null;
            if ($date === null) {
                continue;
            }

            if ($last !== null && ($strict ? $date <= $dates[$last] : $date < $dates[$last])) {
                $problems[$field] = $last;

                continue; // compare later dates with the last good one
            }

            $last = $field;
            $strict = false;
        }

        return $problems;
    }

    /**
     * @return array<string, ?DateTimeInterface>
     */
    public static function of(Election $election): array
    {
        $dates = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $dates[$field] = $election->getAttribute($field);
        }

        return $dates;
    }

    /**
     * @return list<string>
     */
    public static function missing(Election $election): array
    {
        return array_keys(array_filter(self::of($election), fn (?DateTimeInterface $date): bool => $date === null));
    }
}
