<?php

namespace App\Console\Commands;

use App\Services\Voting\SecrecyCheck;
use Illuminate\Console\Command;

/**
 * Ballot secrecy of this installation (read-only). Run before every election.
 */
class VotingSecrecyCheckCommand extends Command
{
    protected $signature = 'eams:voting:secrecy-check {--strict : Fail on warnings as well}';

    protected $description = 'Check that this installation keeps ballots secret';

    public function handle(SecrecyCheck $check): int
    {
        $results = $check->results();
        foreach ($results as $result) {
            match ($result['level']) {
                SecrecyCheck::ERROR => $this->components->error($result['message']),
                SecrecyCheck::WARNING => $this->components->warn($result['message']),
                default => $this->components->info($result['message']),
            };
        }

        $levels = array_column($results, 'level');
        $failed = in_array(SecrecyCheck::ERROR, $levels, true) || ($this->option('strict') && in_array(SecrecyCheck::WARNING, $levels, true));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
