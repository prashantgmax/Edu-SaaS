<?php

namespace Tests\Feature\Results;

use App\Enums\ElectionStatus;
use App\Models\AdminActivityLog;
use App\Models\ElectionResult;
use App\Models\ElectionResultLog;
use App\Services\Admin\AdminActionDenied;
use App\Services\Results\ResultService;
use App\Services\Voting\Ballot\BallotIntegrity;
use App\Support\Ballot\BallotId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsResults;
use Tests\Concerns\BuildsVoting;
use Tests\Concerns\CapturesLogs;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 19: automatic count, candidate-wise and position-wise, only
 * after voting has closed, from intact ballot boxes; recount reproducible.
 */
class ResultCountTest extends TestCase
{
    use BuildsElections, BuildsResults, BuildsVoting, CapturesLogs, CreatesAdmins, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
    }

    private function assertDenied(string $key, callable $step): void
    {
        try {
            $step();
            $this->fail("Expected {$key}.");
        } catch (AdminActionDenied $denied) {
            $this->assertSame($key, $denied->messageKey);
            $this->assertNotSame($key, $denied->userMessage());
        }
    }

    public function test_correct_count_on_a_known_dataset(): void
    {
        $this->votedAndClosed(['president' => [2, 4, 1], 'secretary' => [0, 3, 0]]);
        $this->countVotes();

        $this->assertSame(ElectionStatus::Counting, $this->election->status);
        // Position-wise: [votes, rank, winner, tie]
        $this->assertSame([[2, 2, false, null], [4, 1, true, null], [1, 3, false, null]], $this->resultOf($this->president->id));
        $this->assertSame([[0, 2, false, null], [3, 1, true, null], [0, 2, false, null]], $this->resultOf($this->secretary->id));
        $this->assertSame(6, ElectionResult::query()->count());
        $this->assertSame(1, ElectionResult::query()->distinct()->count('count_digest'));
        $this->assertTrue(ElectionResult::query()->whereNull('published_at')->count() === 6);

        $log = ElectionResultLog::query()->sole();
        $this->assertSame([ResultService::COUNT_RUN, $this->maker->id, ElectionResult::query()->value('count_digest')], [$log->action, $log->actor_user_id, $log->result_digest]);
        $audit = AdminActivityLog::query()->where('action', 'results.counted')->sole();
        $this->assertSame([$this->maker->id, $this->election->id], [$audit->actor_user_id, $audit->election_id]);
    }

    public function test_counting_is_possible_only_after_voting_has_closed(): void
    {
        $this->seedRbac();
        $this->maker = $this->superAdmin();
        $this->openVoting(voters: 1);
        $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]]);
        $results = app(ResultService::class);

        foreach (array_filter(ElectionStatus::cases(), fn ($s) => ! $s->reached(ElectionStatus::VotingClosed)) as $status) {
            $this->inStatus($this->election, $status);
            $this->assertDenied('election_results.blockers.voting_not_closed', fn () => $results->count($this->election, $this->maker));
        }
        // Closed by a changed status alone: no seal, no count.
        $this->inStatus($this->election, ElectionStatus::VotingClosed);
        $this->assertDenied('election_results.blockers.integrity', fn () => $results->count($this->election, $this->maker));
        $this->assertSame(0, ElectionResult::query()->count());
    }

    public function test_the_votes_are_counted_once(): void
    {
        $this->votedAndClosed(['president' => [1, 0, 0]]);
        $this->countVotes();
        $this->assertDenied('election_results.blockers.counted', fn () => $this->countVotes());
        $this->assertSame(1, ElectionResultLog::query()->where('action', ResultService::COUNT_RUN)->count());
        $this->assertSame(6, ElectionResult::query()->count());
    }

    public function test_a_damaged_ballot_box_is_not_counted(): void
    {
        $this->votedAndClosed(['president' => [2, 1, 0]]);
        foreach ([
            fn () => DB::table('ballot_records')->limit(1)->delete(),
            fn () => DB::table('ballot_records')->limit(1)->update(['ballot_option_id' => $this->options[$this->president->id][2]]),
            fn () => DB::table('ballot_box_seals')->limit(1)->update(['ballot_count' => 9]),
            fn () => DB::table('ballot_box_seals')->where('election_position_id', $this->secretary->id)->delete(),
        ] as $i => $damage) {
            $logs = $this->captureLogs();
            DB::beginTransaction();
            $damage();
            $this->assertDenied('election_results.blockers.integrity', fn () => $this->countVotes());
            $this->assertSame(ElectionStatus::VotingClosed, $this->election->fresh()->status, "Damage {$i}");
            $this->assertSame(0, ElectionResult::query()->where('election_id', $this->election->id)->count());
            $this->assertCount(1, array_filter($logs->getRecords(), fn ($r) => str_contains($r->message, 'not counted')));
            DB::rollBack();
        }
    }

    public function test_recount_reproduces_numbers_and_digest(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 1, 2]]);
        $this->countVotes();
        $digest = ElectionResult::query()->value('count_digest');
        $before = ElectionResult::query()->orderBy('id')->get()->toArray();

        $this->assertFalse(ResultService::isVerified($this->election));
        $this->assertTrue($this->verifyResult());
        $this->assertTrue($this->verifyResult(), 'Any number of times.');
        $this->assertTrue(ResultService::isVerified($this->election));
        $this->assertSame(ElectionStatus::ResultPendingApproval, $this->election->status);
        $this->assertSame($before, ElectionResult::query()->orderBy('id')->get()->toArray(), 'Verification changes nothing.');

        $runs = ElectionResultLog::query()->where('action', ResultService::VERIFICATION)->get();
        $this->assertCount(2, $runs);
        $this->assertSame([$digest, true, $this->checker->id], [$runs[0]->result_digest, $runs[0]->details['reproduced'], $runs[0]->actor_user_id]);
        $this->assertSame(2, AdminActivityLog::query()->where('action', 'results.verified')->count());
    }

    public function test_a_result_that_cannot_be_reproduced_goes_no_further(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0]]);
        $this->countVotes();
        foreach ([
            'numbers changed' => fn () => DB::table('election_results')->where('election_position_id', $this->president->id)->where('rank', 1)->update(['votes' => 99]),
            'ballot changed and resealed' => function (): void {
                DB::table('ballot_records')->where('ballot_option_id', $this->options[$this->president->id][0])->limit(1)->delete();
                DB::table('voter_participations')->where('election_position_id', $this->president->id)->limit(1)->delete();
                DB::table('ballot_box_seals')->where('election_position_id', $this->president->id)->delete();
                app(\App\Services\Voting\Ballot\BallotBoxSealService::class)->seal($this->election);
            },
            'ballot removed' => fn () => DB::table('ballot_records')->limit(1)->delete(),
            'ballot exchanged for another with the same choice, and resealed' => function (): void {
                $old = DB::table('ballot_records')->where('election_position_id', $this->president->id)->first();
                $id = BallotId::generate();
                DB::table('ballot_records')->where('id', $old->id)->delete();
                DB::table('ballot_records')->insert(['id' => $id, 'election_id' => $old->election_id, 'election_position_id' => $old->election_position_id, 'ballot_option_id' => $old->ballot_option_id,
                    'integrity_hash' => BallotIntegrity::hash($id, $old->election_id, $old->election_position_id, $old->ballot_option_id)]);
                DB::table('ballot_box_seals')->where('election_position_id', $this->president->id)->delete();
                app(\App\Services\Voting\Ballot\BallotBoxSealService::class)->seal($this->election);
            },
            'digest changed' => fn () => DB::table('election_results')->limit(1)->update(['count_digest' => str_repeat('0', 64)]),
        ] as $name => $change) {
            $logs = $this->captureLogs();
            DB::beginTransaction();
            $change();
            $this->assertFalse($this->verifyResult(), $name);
            $this->assertSame(ElectionStatus::Counting, $this->election->fresh()->status, $name);
            $this->assertFalse(ResultService::isVerified($this->election), $name);
            $this->assertFalse(ElectionResultLog::query()->where('election_id', $this->election->id)->where('action', ResultService::VERIFICATION)->latest('id')->first()->details['reproduced']);
            $this->assertCount(1, array_filter($logs->getRecords(), fn ($r) => str_contains($r->message, 'could not be reproduced')), $name);
            DB::rollBack();
        }
    }

    public function test_a_later_change_makes_an_earlier_verification_worthless(): void
    {
        $this->votedAndClosed(['president' => [3, 1, 0], 'secretary' => [1, 0, 0]]);
        $this->countVotes();
        $this->assertTrue($this->verifyResult());
        DB::table('election_results')->update(['count_digest' => str_repeat('a', 64)]);
        $this->assertFalse(ResultService::isVerified($this->election));
    }

    public function test_verification_needs_a_count(): void
    {
        $this->votedAndClosed(['president' => [1, 0, 0]]);
        $this->assertDenied('election_results.blockers.not_counted', fn () => $this->verifyResult());
    }

    public function test_zero_votes(): void
    {
        $this->votedAndClosed([]);
        $this->countVotes();
        $p = ElectionResult::TIE_PENDING;

        $this->assertSame([[0, 1, false, $p], [0, 1, false, $p], [0, 1, false, $p]], $this->resultOf($this->president->id));
        $this->assertSame([$this->president->id, $this->secretary->id], ResultService::pendingContests($this->election));
        $this->assertSame(0, ElectionResult::query()->where('is_winner', true)->count(), 'Nobody is declared elected without a vote.');
        // Verified, but it stays in counting until a person has decided.
        $this->assertTrue($this->verifyResult());
        $this->assertSame(ElectionStatus::Counting, $this->election->status);
    }

    public function test_several_seats_are_counted_by_the_same_rule(): void
    {
        $this->seedRbac();
        [$this->maker, $this->checker] = [$this->superAdmin(), $this->superAdmin()];
        $this->openVoting(voters: 6);
        foreach ([0, 0, 0, 1, 1, 2] as $voter => $option) {
            $this->castVote($this->voters[$voter], [$this->president->id => $this->options[$this->president->id][$option]]);
        }
        $this->closeVoting();
        DB::table('election_positions')->where('id', $this->president->id)->update(['seats' => 2]); // C-10: not confirmed; counted, if it ever comes to that
        $this->countVotes();

        $this->assertSame([[3, 1, true, null], [2, 2, true, null], [1, 3, false, null]], $this->resultOf($this->president->id));
    }

    public function test_counted_numbers_cannot_be_changed_or_deleted(): void
    {
        $this->votedAndClosed(['president' => [2, 1, 0]]);
        $this->countVotes();
        $row = ElectionResult::query()->where('election_position_id', $this->president->id)->orderBy('rank')->first();

        foreach (['votes' => 9, 'rank' => 3, 'candidate_id' => $row->candidate_id + 1, 'count_digest' => str_repeat('0', 64), 'computed_at' => now()->addDay()] as $field => $value) {
            $this->assertThrows(fn () => $row->fresh()->forceFill([$field => $value])->save(), LogicException::class);
        }
        $this->assertThrows(fn () => $row->fresh()->delete(), LogicException::class);
        $this->assertThrows(fn () => ElectionResultLog::query()->first()->forceFill(['action' => 'x'])->save(), LogicException::class);
        $this->assertThrows(fn () => ElectionResultLog::query()->first()->delete(), LogicException::class);
        $this->assertSame(2, $row->fresh()->votes);
    }

    public function test_the_count_reads_numbers_never_single_ballots(): void
    {
        $this->votedAndClosed(['president' => [2, 1, 0]]);
        DB::enableQueryLog();
        $this->countVotes();
        $this->verifyResult();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $onBallots = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'ballot_records')));
        $this->assertNotEmpty($onBallots);
        foreach ($onBallots as $sql) {
            // Counts per option, digests in the order of the random ids — nothing else.
            $this->assertMatchesRegularExpression('/count\(\*\)|order by `id` asc/', $sql, $sql);
            $this->assertStringNotContainsString('voter_', $sql);
        }
        foreach (array_filter($queries, fn (string $sql): bool => str_contains($sql, 'voter_participations')) as $sql) {
            $this->assertMatchesRegularExpression('/count\(\*\)/', $sql, $sql);
        }
    }
}
