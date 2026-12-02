<?php

namespace Tests\Feature\Voting;

use App\Models\Member;
use App\Models\VoterParticipation;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\BallotBoxCheck;
use App\Services\Voting\Voter\ParticipationLedger;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\TestCase;

/**
 * Roadmap Phase 17, step 6: any failure → full rollback. Never a ballot
 * without participation, never participation without a ballot.
 */
class CastAtomicityTest extends TestCase
{
    use BuildsElections, BuildsVoting, RefreshDatabase;

    private Member $asha;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 06:00:00');
        $this->openVoting();
        $this->asha = $this->voters[0];
        $this->token = $this->sessionFor($this->asha);
    }

    /**
     * @param  Closure(int): void  $put  called with the number of the attempt to store a ballot
     */
    private function storeThat(Closure $put, bool $storesToo = true): void
    {
        $store = new class($put, $storesToo) extends AnonymousBallotStore
        {
            public int $calls = 0;

            public function __construct(private Closure $hook, private bool $storesToo) {}

            public function put(int $electionId, int $contestId, int $optionId): void
            {
                if ($this->storesToo) {
                    parent::put($electionId, $contestId, $optionId);
                }
                ($this->hook)(++$this->calls);
            }
        };
        $this->app->instance(AnonymousBallotStore::class, $store);
    }

    private function both(): array
    {
        return [$this->president->id => $this->options[$this->president->id][0], $this->secretary->id => $this->options[$this->secretary->id][0]];
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(['ballots' => 0, 'voted' => 0, 'rows' => 0], $this->stored());
    }

    private function assertThrown(string $class, array $choices): \Throwable
    {
        try {
            $this->castVote($this->asha, $choices, $this->token);
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);

            return $e;
        }
        $this->fail("Expected {$class}.");
    }

    public function test_ballot_failure_rolls_the_participation_back(): void
    {
        // The database itself refuses: the option belongs to another contest.
        $this->app->instance(AnonymousBallotStore::class, new class extends AnonymousBallotStore
        {
            public function offers(int $electionId, int $contestId, int $optionId): bool
            {
                return true;
            }
        });

        $e = $this->assertThrown(BallotStoreFailed::class, [$this->president->id => $this->options[$this->secretary->id][0]]);
        $this->assertFalse($e->retryable);
        $this->assertNothingStored();
    }

    public function test_a_failure_in_the_second_contest_rolls_the_first_back(): void
    {
        $this->storeThat(function (int $call): void {
            if ($call === 2) {
                throw new RuntimeException('second ballot');
            }
        });
        $this->assertThrown(RuntimeException::class, $this->both());
        $this->assertNothingStored();
    }

    public function test_participation_failure_leaves_no_ballot(): void
    {
        foreach ([1, 2] as $failing) {
            $this->app->instance(ParticipationLedger::class, new class($failing) extends ParticipationLedger
            {
                private int $calls = 0;

                public function __construct(private int $failing) {}

                public function markVoted(VoterParticipation $locked, string $submissionKey): string
                {
                    $reference = parent::markVoted($locked, $submissionKey);
                    if (++$this->calls === $this->failing) {
                        throw new RuntimeException('participation');
                    }

                    return $reference;
                }
            });
            $this->assertThrown(RuntimeException::class, $this->both());
            $this->assertNothingStored();
        }
    }

    public function test_a_failed_vote_can_be_cast_again(): void
    {
        $this->storeThat(fn () => throw new RuntimeException('once'));
        $this->assertThrown(RuntimeException::class, $this->both());
        $this->app->forgetInstance(AnonymousBallotStore::class);

        $this->assertCount(2, $this->castVote($this->asha, $this->both(), $this->token));
        $this->assertSame(['ballots' => 2, 'voted' => 2, 'rows' => 2], $this->stored());
    }

    public function test_the_check_finds_a_ballot_without_participation_and_the_reverse(): void
    {
        $this->castVote($this->asha, $this->both(), $this->token);
        $boxes = app(BallotBoxCheck::class);
        $this->assertSame([], $boxes->problems($this->election));

        \Illuminate\Support\Facades\DB::table('voter_participations')->where('election_position_id', $this->president->id)->delete();
        \Illuminate\Support\Facades\DB::table('ballot_records')->where('election_position_id', $this->secretary->id)->delete();
        $this->assertSame([[1, 0, ['count_mismatch']], [0, 1, ['count_mismatch']]], array_map(fn ($row) => [$row['ballots'], $row['participations'], $row['problems']], $boxes->problems($this->election)));
    }
}
