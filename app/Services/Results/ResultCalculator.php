<?php

namespace App\Services\Results;

use App\Models\ElectionResult;

/**
 * Ranks and winners of one contest from its vote counts (SRS §12). Pure: no
 * database, no rule that was not decided.
 *
 *  - Rank: 1, 2, 2, 4 … (equal votes, equal rank).
 *  - The candidates with the most votes win, as many as there are seats.
 *  - Equal votes at the last seat: nobody is chosen among them — a tie is
 *    decided by an authorized person (BD-26; no lottery, seniority or other
 *    rule is invented).
 *  - Nobody is declared elected without a single vote (BD-69): the same
 *    authorized decision.
 */
final class ResultCalculator
{
    /**
     * @param  list<array{option_id: int, candidate_id: int, display_order: int, votes: int}>  $candidates
     * @return list<array{option_id: int, candidate_id: int, display_order: int, votes: int, rank: int, is_winner: bool, tie_status: ?string}>
     */
    public static function rank(array $candidates, int $seats): array
    {
        usort($candidates, fn (array $a, array $b): int => [$b['votes'], $a['display_order']] <=> [$a['votes'], $b['display_order']]);
        $seats = max(1, $seats);

        // The votes at the last seat (or of the last candidate if there are fewer).
        $boundary = $candidates === [] ? 0 : $candidates[min($seats, count($candidates)) - 1]['votes'];
        $tied = count(array_filter($candidates, fn (array $c): bool => $c['votes'] === $boundary));
        $above = count(array_filter($candidates, fn (array $c): bool => $c['votes'] > $boundary));
        $undecided = $candidates !== [] && ($boundary === 0 || $above + $tied > $seats);

        $ranked = [];
        foreach ($candidates as $i => $candidate) {
            $rank = $i === 0 || $candidate['votes'] !== $candidates[$i - 1]['votes'] ? $i + 1 : $ranked[$i - 1]['rank'];
            $inGroup = $undecided && $candidate['votes'] === $boundary;
            $ranked[] = $candidate + [
                'rank' => $rank,
                'is_winner' => ! $inGroup && $candidate['votes'] >= $boundary && $i < $seats && $candidate['votes'] > 0,
                'tie_status' => $inGroup ? ElectionResult::TIE_PENDING : null,
            ];
        }

        return $ranked;
    }

    /**
     * Seats still to be decided among the pending candidates of a contest.
     *
     * @param  list<array{is_winner: bool, tie_status: ?string}>  $rows
     */
    public static function openSeats(array $rows, int $seats): int
    {
        $winners = count(array_filter($rows, fn (array $row): bool => $row['is_winner'] && $row['tie_status'] === null));

        return max(0, max(1, $seats) - $winners);
    }
}
