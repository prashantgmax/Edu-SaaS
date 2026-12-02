<?php

namespace Tests\Unit\Results;

use App\Models\ElectionResult;
use App\Services\Results\ResultCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Ranks and winners from known numbers (SRS §12): no rule is invented for
 * ties or for posts without votes.
 */
class ResultCalculatorTest extends TestCase
{
    /**
     * @param  array<string, int>  $votes  name => votes, in the order of the ballot
     * @return array<string, array{0: int, 1: bool, 2: ?string}> name => [rank, winner, tie]
     */
    private function rank(array $votes, int $seats = 1): array
    {
        $ids = array_flip(array_keys($votes));
        $rows = [];
        foreach ($votes as $name => $count) {
            $rows[] = ['option_id' => 100 + $ids[$name], 'candidate_id' => 200 + $ids[$name], 'display_order' => $ids[$name] + 1, 'votes' => $count];
        }
        $names = array_flip($ids);
        $result = [];
        foreach (ResultCalculator::rank($rows, $seats) as $row) {
            $result[$names[$row['candidate_id'] - 200]] = [$row['rank'], $row['is_winner'], $row['tie_status']];
        }

        return $result;
    }

    public function test_the_most_votes_win(): void
    {
        $this->assertSame(['B' => [1, true, null], 'C' => [2, false, null], 'A' => [3, false, null]], $this->rank(['A' => 3, 'B' => 9, 'C' => 5]));
    }

    public function test_equal_votes_have_equal_ranks(): void
    {
        $this->assertSame(['A' => [1, true, null], 'B' => [2, false, null], 'C' => [2, false, null], 'D' => [4, false, null]], $this->rank(['A' => 9, 'B' => 4, 'C' => 4, 'D' => 1]));
    }

    public function test_a_tie_for_the_last_seat_is_not_decided(): void
    {
        $p = ElectionResult::TIE_PENDING;
        $this->assertSame(['A' => [1, false, $p], 'B' => [1, false, $p], 'C' => [3, false, null]], $this->rank(['A' => 5, 'B' => 5, 'C' => 2]));
        $this->assertSame(['A' => [1, false, $p], 'B' => [1, false, $p], 'C' => [1, false, $p]], $this->rank(['A' => 5, 'B' => 5, 'C' => 5]));
    }

    public function test_several_seats(): void
    {
        $p = ElectionResult::TIE_PENDING;
        $this->assertSame(['A' => [1, true, null], 'C' => [2, true, null], 'B' => [3, false, null]], $this->rank(['A' => 9, 'B' => 3, 'C' => 7], seats: 2));
        // Tie for the second seat: the first is elected, the second is decided by a person.
        $this->assertSame(['A' => [1, true, null], 'B' => [2, false, $p], 'C' => [2, false, $p], 'D' => [4, false, null]], $this->rank(['A' => 9, 'B' => 4, 'C' => 4, 'D' => 1], seats: 2));
        // Equal votes that both fit into the seats are no tie.
        $this->assertSame(['A' => [1, true, null], 'B' => [1, true, null], 'C' => [3, false, null]], $this->rank(['A' => 6, 'B' => 6, 'C' => 2], seats: 2));
        $this->assertSame(1, ResultCalculator::openSeats([['is_winner' => true, 'tie_status' => null], ['is_winner' => false, 'tie_status' => $p], ['is_winner' => false, 'tie_status' => $p]], 2));
    }

    public function test_nobody_is_elected_without_a_vote(): void
    {
        $p = ElectionResult::TIE_PENDING;
        $this->assertSame(['A' => [1, false, $p], 'B' => [1, false, $p]], $this->rank(['A' => 0, 'B' => 0]));
        $this->assertSame(['A' => [1, false, $p]], $this->rank(['A' => 0]), 'Even if uncontested (BD-17, BD-69).');
        $this->assertSame(['A' => [1, true, null]], $this->rank(['A' => 1]));
        // Fewer candidates than seats: those with votes are elected, a zero is decided by a person.
        $this->assertSame(['A' => [1, true, null], 'B' => [2, false, $p]], $this->rank(['A' => 3, 'B' => 0], seats: 3));
        $this->assertSame(['A' => [1, true, null], 'B' => [2, true, null]], $this->rank(['A' => 3, 'B' => 1], seats: 3));
        $this->assertSame([], ResultCalculator::rank([], 1));
    }

    public function test_the_order_of_the_ballot_plays_no_part_in_who_wins(): void
    {
        $p = ElectionResult::TIE_PENDING;
        foreach ([['A' => 5, 'B' => 5], ['B' => 5, 'A' => 5]] as $votes) {
            $this->assertSame([[1, false, $p], [1, false, $p]], array_values($this->rank($votes)));
        }
    }
}
