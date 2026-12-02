<?php

namespace App\Console\Commands;

use App\Services\Elections\ElectionLifecycle;
use Illuminate\Console\Command;

/**
 * Time-driven election steps (nominations open / close, scrutiny, voting
 * open / close) by server time. Idempotent.
 */
class AdvanceElectionsCommand extends Command
{
    protected $signature = 'eams:elections:advance';

    protected $description = 'Apply the election steps that are due by the published schedule';

    public function handle(ElectionLifecycle $lifecycle): int
    {
        $this->components->info(sprintf('%d election step(s) applied.', $lifecycle->advanceAll()));

        return self::SUCCESS;
    }
}
