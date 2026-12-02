<?php

namespace App\Services\Results;

use App\Enums\ElectionStatus;
use App\Models\BallotBoxSeal;
use App\Models\BallotOption;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionResult;
use App\Models\ElectionResultLog;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\BallotBoxCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vote count and result verification (SRS §12, roadmap Phase 19).
 *
 *  - Only after voting has closed and every ballot box is sealed and intact.
 *  - Counted once; the numbers can never be changed afterwards. Verification
 *    counts again from the ballots and must reproduce the same numbers and
 *    the same digest.
 *  - Reads numbers per candidate only — never a single ballot.
 *  - Every run is written to election_result_logs and the audit trail.
 */
final class ResultService
{
    public const COUNT_RUN = 'count_run';

    public const VERIFICATION = 'verification';

    public const TIE_RESOLUTION = 'tie_resolution';

    public const APPROVAL = 'approval';

    public const PUBLICATION = 'publication';

    public function __construct(
        private readonly AnonymousBallotStore $store,
        private readonly BallotBoxCheck $boxes,
        private readonly ElectionLifecycle $lifecycle,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Why the votes cannot be counted now.
     *
     * @param  list<array{problems: list<string>}>|null  $boxes  result of BallotBoxCheck::check(), if the caller has it already
     * @return list<string>
     */
    public function countBlockers(Election $election, ?array $boxes = null): array
    {
        if ($election->status !== ElectionStatus::VotingClosed) {
            return [$election->status->reached(ElectionStatus::Counting) ? 'election_results.blockers.counted' : 'election_results.blockers.voting_not_closed'];
        }

        $problems = $boxes === null ? $this->boxes->problems($election) : array_filter($boxes, fn (array $row): bool => $row['problems'] !== []);

        return $problems === [] && $this->sealsComplete($election) ? [] : ['election_results.blockers.integrity'];
    }

    /**
     * Automatic count (SRS §12): Voting Closed → Counting.
     *
     * @throws AdminActionDenied
     */
    public function count(Election $election, User $by): void
    {
        DB::transaction(function () use ($election, $by): void {
            $locked = Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
            $blockers = $this->countBlockers($locked);
            if ($blockers !== []) {
                if ($blockers === ['election_results.blockers.integrity']) {
                    Log::channel('election')->critical('Votes were not counted: a ballot box does not pass its integrity check.', ['election_id' => $locked->getKey()]);
                }
                throw new AdminActionDenied($blockers[0]);
            }

            $tally = $this->tally($locked);
            $now = now();
            foreach ($tally['contests'] as $contest) {
                foreach (ResultCalculator::rank($contest['candidates'], $contest['seats']) as $row) {
                    (new ElectionResult)->forceFill([
                        'election_id' => $locked->getKey(),
                        'election_position_id' => $contest['id'],
                        'candidate_id' => $row['candidate_id'],
                        'ballot_option_id' => $row['option_id'],
                        'votes' => $row['votes'],
                        'rank' => $row['rank'],
                        'is_winner' => $row['is_winner'],
                        'tie_status' => $row['tie_status'],
                        'count_digest' => $tally['digest'],
                        'computed_at' => $now,
                    ])->save();
                }
            }

            $pending = self::pendingContests($locked);
            $this->log($locked, self::COUNT_RUN, $tally['digest'], ['contests' => count($tally['contests']), 'pending_decisions' => $pending], $by);
            $this->lifecycle->transition($locked, ElectionStatus::Counting, $by, null, ['count_digest' => $tally['digest']]);
            $this->audit->record('results', 'results.counted', $locked, new: ['count_digest' => $tally['digest'], 'pending_decisions' => $pending], electionId: $locked->getKey(), actor: $by);
        });
    }

    /**
     * Result verification (SRS §12): counted again from the sealed ballots,
     * same numbers and digest. Counting → Result Pending Approval once nothing
     * is left to decide.
     *
     * @return bool the result was reproduced
     *
     * @throws AdminActionDenied
     */
    public function verify(Election $election, User $by): bool
    {
        return DB::transaction(function () use ($election, $by): bool {
            $locked = Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [ElectionStatus::Counting, ElectionStatus::ResultPendingApproval], true)) {
                throw new AdminActionDenied('election_results.blockers.not_counted');
            }

            $problems = $this->boxes->problems($locked) !== [] || ! $this->sealsComplete($locked);
            $tally = $problems ? null : $this->tally($locked);
            $stored = ElectionResult::query()->where('election_id', $locked->getKey())->get();
            $same = $tally !== null
                && $stored->every(fn (ElectionResult $row): bool => hash_equals((string) $row->count_digest, $tally['digest']))
                && self::votesOf($stored) === self::votesOfTally($tally);

            $this->log($locked, self::VERIFICATION, $tally['digest'] ?? null, ['reproduced' => $same, 'integrity' => ! $problems], $by);
            $this->audit->record('results', 'results.verified', $locked, new: ['reproduced' => $same, 'count_digest' => $tally['digest'] ?? null], electionId: $locked->getKey(), actor: $by);

            if (! $same) {
                Log::channel('election')->critical('The result could not be reproduced from the ballots.', ['election_id' => $locked->getKey()]);

                return false;
            }
            if ($locked->status === ElectionStatus::Counting && self::pendingContests($locked) === []) {
                $this->lifecycle->transition($locked, ElectionStatus::ResultPendingApproval, $by, null, ['count_digest' => $tally['digest']]);
            }

            return true;
        });
    }

    /**
     * Counted again right now: the ballot boxes are intact and give the stored
     * numbers and check value. Asked before every approval and publication.
     */
    public function reproduces(Election $election): bool
    {
        if ($this->boxes->problems($election) !== [] || ! $this->sealsComplete($election)) {
            return false;
        }
        $tally = $this->tally($election);
        $stored = ElectionResult::query()->where('election_id', $election->getKey())->get();

        return $stored->isNotEmpty()
            && $stored->every(fn (ElectionResult $row): bool => hash_equals((string) $row->count_digest, $tally['digest']))
            && self::votesOf($stored) === self::votesOfTally($tally);
    }

    /**
     * The last verification reproduced the result that is stored now.
     */
    public static function isVerified(Election $election): bool
    {
        $last = ElectionResultLog::query()->where('election_id', $election->getKey())->where('action', self::VERIFICATION)->latest('id')->first();
        $digest = ElectionResult::query()->where('election_id', $election->getKey())->value('count_digest');

        return $last !== null && ($last->details['reproduced'] ?? false) === true && $digest !== null && hash_equals((string) $digest, (string) $last->result_digest);
    }

    /**
     * Contests that wait for an authorized decision (tie or no votes).
     *
     * @return list<int>
     */
    public static function pendingContests(Election $election): array
    {
        return ElectionResult::query()->where('election_id', $election->getKey())->where('tie_status', ElectionResult::TIE_PENDING)
            ->distinct()->orderBy('election_position_id')->pluck('election_position_id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Digest of everything that is approved and published: numbers, ranks,
     * winners, decisions.
     */
    public static function resultDigest(Election $election): ?string
    {
        $rows = ElectionResult::query()->where('election_id', $election->getKey())->orderBy('election_position_id')->orderBy('ballot_option_id')->get();
        if ($rows->isEmpty()) {
            return null;
        }

        return hash('sha256', "result-v1|{$election->getKey()}\n".$rows->map(fn (ElectionResult $r): string => implode('|', [
            $r->election_position_id, $r->ballot_option_id, $r->candidate_id, $r->votes, $r->rank, $r->is_winner ? 1 : 0, (string) $r->tie_status, $r->count_digest,
        ]))->implode("\n"));
    }

    public function log(Election $election, string $action, ?string $digest, array $details, ?User $by, ?int $contestId = null): void
    {
        (new ElectionResultLog)->forceFill([
            'election_id' => $election->getKey(),
            'election_position_id' => $contestId,
            'action' => $action,
            'result_digest' => $digest,
            'details' => $details,
            'actor_user_id' => $by?->getKey(),
        ])->save();
    }

    /**
     * Votes per candidate of every contest, and their digest: the seals and
     * the numbers, in a fixed order.
     *
     * @return array{digest: string, contests: list<array{id: int, seats: int, candidates: list<array{option_id: int, candidate_id: int, display_order: int, votes: int}>}>}
     */
    private function tally(Election $locked): array
    {
        $lines = ["count-v1|{$locked->getKey()}"];
        $contests = [];
        foreach (ElectionPosition::query()->where('election_id', $locked->getKey())->orderBy('id')->get() as $contest) {
            $votes = $this->store->tally($locked, (int) $contest->getKey());
            $seal = BallotBoxSeal::query()->where('election_position_id', $contest->getKey())->firstOrFail();
            $lines[] = implode('|', ['box', $contest->getKey(), $seal->ballot_count, $seal->digest]);

            $candidates = [];
            foreach (BallotOption::query()->where('election_position_id', $contest->getKey())->orderBy('id')->get() as $option) {
                $count = (int) ($votes[(int) $option->getKey()] ?? 0);
                $lines[] = implode('|', ['votes', $contest->getKey(), $option->getKey(), $option->candidate_id, $count]);
                $candidates[] = ['option_id' => (int) $option->getKey(), 'candidate_id' => (int) $option->candidate_id, 'display_order' => (int) $option->display_order, 'votes' => $count];
            }
            $contests[] = ['id' => (int) $contest->getKey(), 'seats' => (int) $contest->seats, 'candidates' => $candidates];
        }

        return ['digest' => hash('sha256', implode("\n", $lines)), 'contests' => $contests];
    }

    private function sealsComplete(Election $election): bool
    {
        return ElectionPosition::query()->where('election_id', $election->getKey())->count()
            === BallotBoxSeal::query()->where('election_id', $election->getKey())->count();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ElectionResult>  $rows
     * @return array<string, int>
     */
    private static function votesOf($rows): array
    {
        $votes = $rows->mapWithKeys(fn (ElectionResult $r): array => [$r->election_position_id.'|'.$r->ballot_option_id => (int) $r->votes])->all();
        ksort($votes);

        return $votes;
    }

    /**
     * @param  array{contests: list<array{id: int, candidates: list<array{option_id: int, votes: int}>}>}  $tally
     * @return array<string, int>
     */
    private static function votesOfTally(array $tally): array
    {
        $votes = [];
        foreach ($tally['contests'] as $contest) {
            foreach ($contest['candidates'] as $candidate) {
                $votes[$contest['id'].'|'.$candidate['option_id']] = $candidate['votes'];
            }
        }
        ksort($votes);

        return $votes;
    }
}
