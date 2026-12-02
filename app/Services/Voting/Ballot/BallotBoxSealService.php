<?php

namespace App\Services\Voting\Ballot;

use App\Enums\ElectionStatus;
use App\Models\BallotBoxSeal;
use App\Models\Election;
use App\Models\ElectionPosition;

/**
 * BALLOT SIDE. Seals every contest's ballot box when voting closes: number of
 * ballots and a digest over them, sorted by random id. Runs in the transaction
 * that closes voting and holds the election row, so it waits for every vote
 * that is still being cast. A seal is made once and never changed.
 */
final class BallotBoxSealService
{
    public const ALGORITHM = 'sha256/ballot-box-v1';

    public function __construct(private readonly AnonymousBallotStore $store) {}

    /**
     * @return list<BallotBoxSeal>
     *
     * @throws BallotBoxLocked
     */
    public function seal(Election $locked): array
    {
        if (! $locked->status->reached(ElectionStatus::VotingClosed)) {
            throw new BallotBoxLocked('The ballot box is sealed when voting is closed.');
        }

        return ElectionPosition::query()->where('election_id', $locked->getKey())->orderBy('id')->get()
            ->map(function (ElectionPosition $contest) use ($locked): BallotBoxSeal {
                $existing = BallotBoxSeal::query()->where('election_position_id', $contest->getKey())->first();
                if ($existing !== null) {
                    return $existing;
                }

                $box = $this->store->digest((int) $locked->getKey(), (int) $contest->getKey(), latest: true);
                $seal = (new BallotBoxSeal)->forceFill([
                    'election_id' => $locked->getKey(),
                    'election_position_id' => $contest->getKey(),
                    'ballot_count' => $box['count'],
                    'digest' => $box['digest'],
                    'algorithm' => self::ALGORITHM,
                    'sealed_at' => now(),
                ]);
                $seal->save();

                return $seal;
            })->values()->all();
    }

    /**
     * The ballots are exactly those that were sealed.
     */
    public function verify(BallotBoxSeal $seal): bool
    {
        $box = $this->store->digest((int) $seal->election_id, (int) $seal->election_position_id);

        return $seal->algorithm === self::ALGORITHM && $box['count'] === $seal->ballot_count && hash_equals((string) $seal->digest, $box['digest']);
    }
}
