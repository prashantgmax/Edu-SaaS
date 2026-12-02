<?php

namespace Tests\Unit\Elections;

use App\Support\Elections\ElectionSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Nomination Start < Nomination End ≤ Scrutiny ≤ Withdrawal ≤ Final
 *   < Voting Start < Voting End ≤ Result (R-8.1-03).
 */
class ScheduleValidationTest extends TestCase
{
    /**
     * @param  array<string, ?int>  $overrides  days
     * @return array<string, ?CarbonImmutable>
     */
    private function dates(array $overrides = []): array
    {
        $days = array_replace([
            'nomination_starts_at' => 0, 'nomination_ends_at' => 10, 'scrutiny_at' => 12, 'withdrawal_ends_at' => 14,
            'final_candidates_at' => 16, 'voting_starts_at' => 20, 'voting_ends_at' => 22, 'result_at' => 23,
        ], $overrides);

        return array_map(fn (?int $day) => $day === null ? null : CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC')->addDays($day), $days);
    }

    public function test_the_srs_fields_in_their_order(): void
    {
        $this->assertSame([
            'nomination_starts_at', 'nomination_ends_at', 'scrutiny_at', 'withdrawal_ends_at',
            'final_candidates_at', 'voting_starts_at', 'voting_ends_at', 'result_at',
        ], array_keys(ElectionSchedule::FIELDS));
        $this->assertSame([], ElectionSchedule::problems($this->dates()));
        $this->assertSame([], ElectionSchedule::problems([]));
    }

    public function test_where_equal_dates_are_allowed(): void
    {
        $this->assertSame([], ElectionSchedule::problems($this->dates(['scrutiny_at' => 10, 'withdrawal_ends_at' => 10, 'final_candidates_at' => 10, 'result_at' => 22])));
    }

    public function test_where_equal_dates_are_not_allowed(): void
    {
        $this->assertSame(['nomination_ends_at' => 'nomination_starts_at'], ElectionSchedule::problems($this->dates(['nomination_ends_at' => 0])));
        $this->assertSame(['voting_starts_at' => 'final_candidates_at'], ElectionSchedule::problems($this->dates(['voting_starts_at' => 16])));
        $this->assertSame(['voting_ends_at' => 'voting_starts_at'], ElectionSchedule::problems($this->dates(['voting_ends_at' => 20])));
    }

    public function test_every_field_that_is_too_early_is_found(): void
    {
        $fields = array_keys(ElectionSchedule::FIELDS);
        foreach (array_slice($fields, 1) as $i => $field) {
            $problems = ElectionSchedule::problems($this->dates([$field => -5]));
            $this->assertSame([$field => $fields[$i]], $problems, $field);
        }
    }

    public function test_dates_that_are_still_empty_are_skipped_but_not_the_order_across_them(): void
    {
        $this->assertSame([], ElectionSchedule::problems($this->dates(['scrutiny_at' => null, 'withdrawal_ends_at' => null])));
        $this->assertSame(['final_candidates_at' => 'nomination_ends_at'], ElectionSchedule::problems($this->dates(['scrutiny_at' => null, 'withdrawal_ends_at' => null, 'final_candidates_at' => 9])));

        // A strict step hidden between two empty dates still counts.
        $this->assertSame(['scrutiny_at' => 'nomination_starts_at'], ElectionSchedule::problems($this->dates(['nomination_ends_at' => null, 'scrutiny_at' => 0])));
        $this->assertSame([], ElectionSchedule::problems($this->dates(['nomination_ends_at' => null, 'scrutiny_at' => 1])));
        $this->assertSame(['result_at' => 'voting_starts_at'], ElectionSchedule::problems($this->dates(['voting_ends_at' => null, 'result_at' => 20])));
    }
}
