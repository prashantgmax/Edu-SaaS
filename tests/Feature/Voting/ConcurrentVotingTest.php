<?php

namespace Tests\Feature\Voting;

use App\Enums\ElectionStatus;
use App\Models\BallotBoxSeal;
use App\Models\Member;
use App\Models\VoterParticipation;
use App\Models\VotingSession;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotStoreFailed;
use App\Services\Voting\BallotBoxCheck;
use App\Services\Voting\Voter\ParticipationLedger;
use App\Services\Voting\VotingDenied;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDOException;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsElections;
use Tests\Concerns\BuildsVoting;
use Tests\TestCase;

/**
 * Real parallel PHP processes and real InnoDB locks (R-11.2-01): one vote per
 * contest, no voter blocks another, and no vote slips past the seal.
 */
class ConcurrentVotingTest extends TestCase
{
    use BuildsElections, BuildsVoting, DatabaseMigrations;

    /**
     * Voting is open now, in real time (child processes cannot travel).
     */
    private function openVotingNow(int $voters, string $ends = '+1 hour'): void
    {
        $this->openVoting($voters);
        $this->travelBack();
        DB::table('elections')->where('id', $this->election->id)->update(['voting_starts_at' => now()->subHour(), 'voting_ends_at' => now()->modify($ends)]);
        $this->election->refresh();
        $this->assertTrue(ElectionLifecycle::votingOpen($this->election));
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string, 3: string}>  $calls  command, member id, token or step-up id, choices
     * @return list<string>
     */
    private function inParallel(array $calls, float $startAt): array
    {
        $connection = config('database.default');
        $processes = array_map(function (array $call) use ($startAt, $connection): Process {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/cast_vote.php'), $call[0], (string) $this->election->id, (string) $call[1], $call[2], $call[3], sprintf('%.4F', $call[4] ?? $startAt), ...(isset($call[5]) ? [$call[5]] : [])],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_DATABASE' => (string) config("database.connections.{$connection}.database"), 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array', 'LOG_STACK' => 'discard'],
            );
            $process->setTimeout(180);
            $process->start();

            return $process;
        }, $calls);

        return array_map(function (Process $process): string {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

            return trim($process->getOutput());
        }, $processes);
    }

    private function choice(int $option, bool $both = false): string
    {
        $choice = $this->president->id.':'.$this->options[$this->president->id][$option];

        return $both ? $choice.','.$this->secretary->id.':'.$this->options[$this->secretary->id][$option] : $choice;
    }

    public function test_parallel_votes(): void
    {
        $this->openVotingNow(voters: 9);
        [$asha] = $this->voters;

        // One member, eight requests at once for the same contest, different choices.
        $token = $this->sessionFor($asha);
        $outcomes = $this->inParallel(array_map(fn (int $i) => ['cast', $asha->id, $token, $this->choice($i % 3)], range(0, 7)), microtime(true) + 8);
        $this->assertSame(['OK 1' => 1, 'DENIED voting.errors.already_voted' => 7], array_replace(['OK 1' => 0], array_count_values($outcomes)), implode(' | ', $outcomes));
        $this->assertSame(['ballots' => 1, 'voted' => 1, 'rows' => 1], $this->stored());

        // A double click: the same submission six times at once is one vote, and everybody gets an answer.
        $same = bin2hex(random_bytes(32));
        $at = microtime(true) + 8;
        $outcomes = $this->inParallel(array_fill(0, 6, ['cast', $asha->id, $token, $this->secretary->id.':'.$this->options[$this->secretary->id][1], $at, $same]), $at);
        sort($outcomes);
        $this->assertSame(['OK 1', 'OK 1 again', 'OK 1 again', 'OK 1 again', 'OK 1 again', 'OK 1 again'], $outcomes);
        $this->assertSame(['ballots' => 2, 'voted' => 2, 'rows' => 2], $this->stored());

        // Eight members at once, both contests: nobody is turned away.
        $others = array_slice($this->voters, 1);
        $calls = array_map(fn (Member $voter, int $i) => ['cast', $voter->id, $this->sessionFor($voter), $this->choice($i % 3, both: true)], $others, array_keys($others));
        $outcomes = $this->inParallel($calls, microtime(true) + 8);
        $this->assertSame(array_fill(0, 8, 'OK 2'), $outcomes);
        $this->assertSame(['ballots' => 18, 'voted' => 18, 'rows' => 18], $this->stored());

        // One step-up code, six requests at once → one session.
        $stepUp = $this->stepUp($asha->user);
        $before = VotingSession::query()->count();
        $outcomes = $this->inParallel(array_fill(0, 6, ['open', $asha->id, (string) $stepUp->id, '-']), microtime(true) + 8);
        $this->assertSame(['OK' => 1, 'DENIED voting.errors.step_up' => 5], array_replace(['OK' => 0], array_count_values($outcomes)), implode(' | ', $outcomes));
        $this->assertSame($before + 1, VotingSession::query()->count());

        // Six members open sessions at once: nobody is turned away.
        $outcomes = $this->inParallel(array_map(fn (Member $voter) => ['open', $voter->id, (string) $this->stepUp($voter->user)->id, '-'], array_slice($this->voters, 0, 6)), microtime(true) + 8);
        $this->assertSame(array_fill(0, 6, 'OK'), $outcomes);

        $this->assertSame([], app(BallotBoxCheck::class)->problems($this->election));
        $this->retriesAndTransactions();
    }

    public function test_votes_racing_the_close(): void
    {
        $this->openVotingNow(voters: 10);
        $tokens = array_map(fn (Member $voter) => $this->sessionFor($voter), $this->voters);
        $end = microtime(true) + 14;
        // The database keeps whole seconds.
        $end = ceil($end);
        DB::table('elections')->where('id', $this->election->id)->update(['voting_ends_at' => \Carbon\CarbonImmutable::createFromTimestamp((int) $end)]);
        DB::table('voting_sessions')->update(['expires_at' => now()->addHour()]); // only the window decides

        // Votes from just before until just after the end, while two processes keep closing.
        $calls = [['advance', 0, '-', '-', $end - 0.3], ['advance', 0, '-', '-', $end - 0.3]];
        foreach ($this->voters as $i => $voter) {
            $calls[] = ['cast', $voter->id, $tokens[$i], $this->choice($i % 3, both: true), $end - 0.45 + $i * 0.06];
        }
        $outcomes = $this->inParallel($calls, $end);

        $this->assertSame(['CLOSED voting_closed', 'CLOSED voting_closed'], array_slice($outcomes, 0, 2));
        $votes = array_count_values(array_slice($outcomes, 2));
        $this->assertSame([], array_diff(array_keys($votes), ['OK 2', 'DENIED voting.errors.not_open']), implode(' | ', $outcomes));
        $cast = $votes['OK 2'] ?? 0;
        $this->assertGreaterThan(0, $cast, implode(' | ', $outcomes));
        $this->assertSame(['ballots' => $cast * 2, 'voted' => $cast * 2, 'rows' => $cast * 2], $this->stored());
        $this->assertSame([$cast, $cast], BallotBoxSeal::query()->pluck('ballot_count')->all(), 'Every confirmed vote is in the sealed box.');
        $this->assertSame([], app(BallotBoxCheck::class)->problems($this->election));

        $this->closeWaitsForAVoteInProgress();
    }

    /**
     * A vote that is being cast holds the election: the box is sealed after it
     * and with it — even if the time is over when the vote is stored.
     */
    private function closeWaitsForAVoteInProgress(): void
    {
        foreach (['ballot_box_seals', 'ballot_records', 'voter_participations'] as $table) {
            DB::table($table)->delete();
        }
        $end = now()->addSeconds(60);
        DB::table('elections')->where('id', $this->election->id)->update(['status' => ElectionStatus::VotingOpen->value, 'voting_ends_at' => $end]);
        $this->election->refresh();
        $token = $this->sessionFor($this->voters[0]);

        // This process stays at this moment; for everybody else voting ends in three seconds.
        $this->travelTo(now());
        $end = now()->addSeconds(3)->startOfSecond();
        DB::table('elections')->where('id', $this->election->id)->update(['voting_ends_at' => $end]);
        DB::table('voting_sessions')->update(['expires_at' => now()->addHour()]);

        $closer = new Process([PHP_BINARY, base_path('tests/Support/cast_vote.php'), 'advance', (string) $this->election->id, '0', '-', '-', '0'], base_path(),
            ['APP_ENV' => 'testing', 'DB_DATABASE' => (string) config('database.connections.'.config('database.default').'.database'), 'CACHE_STORE' => 'array', 'LOG_STACK' => 'discard']);
        $closer->setTimeout(120);
        $closer->start();
        $this->app->instance(AnonymousBallotStore::class, new class(function () use ($end): void {
            while (microtime(true) < $end->getTimestamp() + 5) { // the closer wants to close by now
                usleep(100_000);
            }
        }) extends AnonymousBallotStore
        {

            public function __construct(private Closure $hook) {}

            // Before anything of this vote is written: only the lock on the election holds the closer up.
            public function offers(int $electionId, int $contestId, int $optionId): bool
            {
                ($this->hook)();

                return parent::offers($electionId, $contestId, $optionId);
            }
        });

        $this->assertCount(1, $this->castVote($this->voters[0], [$this->president->id => $this->options[$this->president->id][0]], $token));
        $this->app->forgetInstance(AnonymousBallotStore::class);
        $closer->wait();
        $this->assertSame('CLOSED voting_closed', trim($closer->getOutput()), $closer->getErrorOutput());
        $this->assertSame([1, 0], BallotBoxSeal::query()->orderBy('election_position_id')->pluck('ballot_count')->all());
        $this->assertSame([], app(BallotBoxCheck::class)->problems($this->election));
    }

    private function latecomer(): Member
    {
        $member = Member::factory()->approved()->create();
        $this->addToList($member);

        return $member;
    }

    /**
     * Needs a transaction of its own, so it cannot run inside RefreshDatabase.
     */
    private function retriesAndTransactions(): void
    {
        $contest = $this->secretary;
        $asha = $this->latecomer(); // has not voted
        $choice = [$contest->id => $this->options[$contest->id][0]];
        $token = $this->sessionFor($asha);
        $start = $this->stored();

        // Nothing is ever written outside a transaction.
        $this->assertThrows(fn () => app(AnonymousBallotStore::class)->put($this->election->id, $contest->id, $choice[$contest->id]), LogicException::class);
        $entry = \App\Models\VoterEligibility::query()->where('member_id', $asha->id)->sole();
        $this->assertThrows(fn () => app(ParticipationLedger::class)->lock($this->election, $contest->id, $asha, $entry), LogicException::class);
        $this->assertThrows(fn () => app(ParticipationLedger::class)->markVoted(new VoterParticipation, 'key'), LogicException::class);
        $this->assertSame($start, $this->stored());

        $deadlock = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';
        $store = fn (Closure $hook) => new class($hook) extends AnonymousBallotStore
        {
            public int $calls = 0;

            public function __construct(private Closure $hook) {}

            public function put(int $electionId, int $contestId, int $optionId): void
            {
                parent::put($electionId, $contestId, $optionId);
                ($this->hook)(++$this->calls);
            }
        };
        $vote = fn () => $this->castVote($asha, $choice, $token);

        // Other errors are not tried again; deadlocks are, three times.
        foreach ([['Integrity constraint violation', 1], [$deadlock, 3]] as [$message, $attempts]) {
            $this->app->instance(AnonymousBallotStore::class, $failing = $store(fn () => throw BallotStoreFailed::from(new PDOException($message))));
            $this->assertThrows($vote, BallotStoreFailed::class);
            $this->assertSame($attempts, $failing->calls, $message);
            $this->assertSame($start, $this->stored());
        }
        // A refusal is final.
        $this->app->instance(AnonymousBallotStore::class, $failing = $store(fn () => throw new VotingDenied('voting.errors.not_open')));
        $this->assertThrows($vote, VotingDenied::class);
        $this->assertSame(1, $failing->calls);
        // Inside somebody else's transaction there is no second attempt: a deadlock has ended that one too.
        $this->app->instance(AnonymousBallotStore::class, $failing = $store(fn () => throw BallotStoreFailed::from(new PDOException($deadlock))));
        $this->assertThrows(fn () => DB::transaction($vote), BallotStoreFailed::class);
        $this->assertSame(1, $failing->calls);
        $this->assertSame($start, $this->stored());

        // A deadlock on either side, then success: stored once.
        $this->app->instance(AnonymousBallotStore::class, $failing = $store(function (int $call) use ($deadlock): void {
            if ($call === 1) {
                throw BallotStoreFailed::from(new PDOException($deadlock));
            }
        }));
        $this->app->instance(ParticipationLedger::class, new class($deadlock) extends ParticipationLedger
        {
            private int $calls = 0;

            public function __construct(private string $deadlock) {}

            public function markVoted(VoterParticipation $locked, string $submissionKey): string
            {
                $reference = parent::markVoted($locked, $submissionKey);
                if (++$this->calls === 1) {
                    throw new PDOException($this->deadlock);
                }

                return $reference;
            }
        });
        $this->assertCount(1, $vote());
        $this->assertSame(2, $failing->calls);
        $this->assertSame(array_map(fn (int $n) => $n + 1, $start), $this->stored());
    }
}
