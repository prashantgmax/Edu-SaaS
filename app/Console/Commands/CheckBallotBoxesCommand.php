<?php

namespace App\Console\Commands;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Services\Voting\BallotBoxCheck;
use Illuminate\Console\Command;

/**
 * Integrity of the ballot boxes: ballots = participations, seals intact, no
 * ballot changed. Shows numbers only, after voting has closed (read-only).
 */
class CheckBallotBoxesCommand extends Command
{
    protected $signature = 'eams:voting:check-boxes {election : Election id}';

    protected $description = 'Check the sealed ballot boxes of an election';

    public function handle(BallotBoxCheck $boxes): int
    {
        $election = Election::query()->find($this->argument('election'));
        if ($election === null || ! $election->status->reached(ElectionStatus::VotingClosed)) {
            $this->components->error('There is no such election with closed voting.');

            return self::FAILURE;
        }

        $rows = $boxes->check($election);
        $this->table(['Contest', 'Ballots', 'Participations', 'Sealed', 'Result'],
            array_map(fn (array $row): array => [$row['contest_id'], $row['ballots'], $row['participations'], $row['sealed'] ?? '-', $row['problems'] === [] ? 'ok' : implode(', ', $row['problems'])], $rows));

        return array_filter(array_column($rows, 'problems')) === [] ? self::SUCCESS : self::FAILURE;
    }
}
