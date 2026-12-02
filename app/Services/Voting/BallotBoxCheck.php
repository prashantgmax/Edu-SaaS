<?php

namespace App\Services\Voting;

use App\Models\BallotBoxSeal;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Services\Voting\Ballot\AnonymousBallotStore;
use App\Services\Voting\Ballot\BallotBoxSealService;
use App\Services\Voting\Voter\ParticipationLedger;

/**
 * Integrity of the ballot boxes of an election (SRS §11.2 "Result
 * Verification"). Compares numbers of both sides — never rows.
 */
final class BallotBoxCheck
{
    public function __construct(
        private readonly AnonymousBallotStore $store,
        private readonly BallotBoxSealService $seals,
        private readonly ParticipationLedger $ledger,
    ) {}

    /**
     * @return list<array{contest_id: int, ballots: int, participations: int, sealed: ?int, problems: list<string>}>
     */
    public function check(Election $election): array
    {
        return ElectionPosition::query()->where('election_id', $election->getKey())->orderBy('id')->get()
            ->map(function (ElectionPosition $contest) use ($election): array {
                $id = (int) $contest->getKey();
                $seal = BallotBoxSeal::query()->where('election_position_id', $id)->first();
                $row = ['contest_id' => $id, 'ballots' => $this->store->count($id), 'participations' => $this->ledger->count($id), 'sealed' => $seal?->ballot_count, 'problems' => []];

                if ($row['ballots'] !== $row['participations']) {
                    $row['problems'][] = 'count_mismatch';
                }
                if ($this->store->damaged((int) $election->getKey(), $id) > 0) {
                    $row['problems'][] = 'damaged_ballots';
                }
                if ($seal !== null && ! $this->seals->verify($seal)) {
                    $row['problems'][] = 'seal_broken';
                }

                return $row;
            })->values()->all();
    }

    /**
     * @return list<array{contest_id: int, ballots: int, participations: int, sealed: ?int, problems: list<string>}>
     */
    public function problems(Election $election): array
    {
        return array_values(array_filter($this->check($election), fn (array $row): bool => $row['problems'] !== []));
    }
}
