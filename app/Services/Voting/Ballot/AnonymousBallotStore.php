<?php

namespace App\Services\Voting\Ballot;

use App\Enums\ElectionStatus;
use App\Models\BallotBoxSeal;
use App\Models\BallotOption;
use App\Models\BallotRecord;
use App\Models\Election;
use App\Support\Ballot\BallotId;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use SensitiveParameter;
use Throwable;

/**
 * BALLOT SIDE — the Anonymous Ballot Store (SRS §11.2). Knows what was chosen
 * and nothing about who chose it: no account, no session, no time, no
 * reference ever comes in here.
 *
 *  - Stores through the bare database connection: no query log, no query or
 *    model event, no exception and no slow query log ever sees a choice.
 *  - Reads only numbers and digests, never in the order of insertion.
 *  - Nothing can be changed or removed.
 */
class AnonymousBallotStore
{
    /**
     * Is this one of the choices of the contest? The choice itself is not part
     * of the query.
     */
    public function offers(int $electionId, int $contestId, #[SensitiveParameter] int $optionId): bool
    {
        return in_array($optionId, BallotOption::query()->where('election_id', $electionId)->where('election_position_id', $contestId)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all(), true);
    }

    /**
     * Only inside the cast transaction.
     *
     * @throws BallotStoreFailed
     */
    public function put(int $electionId, int $contestId, #[SensitiveParameter] int $optionId): void
    {
        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('Ballots are stored only inside the cast transaction.');
        }

        $pdo = DB::connection()->getPdo();
        try {
            $id = BallotId::generate();
            // Whatever the server is set to: this statement never reaches its slow query log.
            $pdo->exec('SET SESSION long_query_time = 31536000');
            $insert = $pdo->prepare('insert into `ballot_records` (`id`, `election_id`, `election_position_id`, `ballot_option_id`, `integrity_hash`) values (?, ?, ?, ?, ?)');
            $insert->bindValue(1, $id);
            $insert->bindValue(2, $electionId, PDO::PARAM_INT);
            $insert->bindValue(3, $contestId, PDO::PARAM_INT);
            $insert->bindValue(4, $optionId, PDO::PARAM_INT);
            $insert->bindValue(5, BallotIntegrity::hash($id, $electionId, $contestId, $optionId));
            $insert->execute();
        } catch (Throwable $e) {
            throw BallotStoreFailed::from($e);
        } finally {
            self::restoreSlowLog($pdo);
        }
    }

    public function isSealed(int $contestId): bool
    {
        return BallotBoxSeal::query()->where('election_position_id', $contestId)->exists();
    }

    public function count(int $contestId): int
    {
        return BallotRecord::query()->where('election_position_id', $contestId)->count();
    }

    /**
     * Number and digest of a contest's ballots, sorted by their random ids —
     * the same ballots always give the same digest, and the order of casting
     * plays no part (a chain in that order would reveal it).
     *
     * @param  bool  $latest  read what is committed now, whatever this transaction has read before
     * @return array{count: int, digest: string}
     */
    public function digest(int $electionId, int $contestId, bool $latest = false): array
    {
        $context = hash_init('sha256');
        hash_update($context, implode('|', ['ballot-box-v1', $electionId, $contestId])."\n");
        $count = 0;
        foreach ($this->rows($contestId, $latest) as $row) {
            hash_update($context, implode('|', [$row->id, $row->election_id, $row->election_position_id, $row->ballot_option_id, $row->integrity_hash])."\n");
            $count++;
        }

        return ['count' => $count, 'digest' => hash_final($context)];
    }

    /**
     * Ballots that were changed, or that do not belong here.
     */
    public function damaged(int $electionId, int $contestId): int
    {
        $options = BallotOption::query()->where('election_id', $electionId)->where('election_position_id', $contestId)->pluck('id')->flip();
        $damaged = 0;
        foreach ($this->rows($contestId) as $row) {
            $genuine = BallotId::isValid((string) $row->id)
                && (int) $row->election_id === $electionId
                && $options->has((int) $row->ballot_option_id)
                && hash_equals(BallotIntegrity::hash((string) $row->id, (int) $row->election_id, (int) $row->election_position_id, (int) $row->ballot_option_id), (string) $row->integrity_hash);
            $damaged += $genuine ? 0 : 1;
        }

        return $damaged;
    }

    /**
     * Votes per choice. Hidden until voting is closed and the box is sealed
     * (BD-24, secure default).
     *
     * @return array<int, int> ballot option id => votes
     *
     * @throws BallotBoxLocked
     */
    public function tally(Election $election, int $contestId): array
    {
        $current = Election::query()->findOrFail($election->getKey());
        if (config('voting.live_tallies') !== true && (! $current->status->reached(ElectionStatus::VotingClosed) || ! $this->isSealed($contestId))) {
            throw new BallotBoxLocked('Votes are not counted before the ballot box is closed and sealed.');
        }

        $votes = BallotOption::query()->where('election_id', $current->getKey())->where('election_position_id', $contestId)->orderBy('display_order')
            ->pluck('id')->mapWithKeys(fn ($id): array => [(int) $id => 0])->all();
        $counted = BallotRecord::query()->where('election_id', $current->getKey())->where('election_position_id', $contestId)->toBase()
            ->selectRaw('ballot_option_id, count(*) as total')->groupBy('ballot_option_id')->get();
        foreach ($counted as $row) {
            $votes[(int) $row->ballot_option_id] = (int) $row->total;
        }

        return $votes;
    }

    /**
     * In the order of the random ids, never of insertion.
     *
     * @return iterable<object>
     */
    private function rows(int $contestId, bool $latest = false): iterable
    {
        return BallotRecord::query()->where('election_position_id', $contestId)->toBase()
            ->select(['id', 'election_id', 'election_position_id', 'ballot_option_id', 'integrity_hash'])
            ->when($latest, fn ($query) => $query->sharedLock())
            ->lazyById(2000, 'id');
    }

    private static function restoreSlowLog(PDO $pdo): void
    {
        try {
            $pdo->exec('SET SESSION long_query_time = @@GLOBAL.long_query_time');
        } catch (Throwable) {
            // The connection is gone, and with it the setting.
        }
    }
}
