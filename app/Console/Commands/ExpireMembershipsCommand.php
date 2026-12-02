<?php

namespace App\Console\Commands;

use App\Services\Membership\MembershipExpiryService;
use Illuminate\Console\Command;

/**
 * Expiry job (C-12). Does nothing until it is enabled with grace days (BD-05).
 */
class ExpireMembershipsCommand extends Command
{
    protected $signature = 'eams:memberships:expire';

    protected $description = 'Mark memberships Expired after their validity ends (off until BD-05 is confirmed)';

    public function handle(MembershipExpiryService $expiry): int
    {
        if (! MembershipExpiryService::isEnabled()) {
            $this->components->warn('The expiry job is switched off: the renewal and grace rules are not confirmed (BD-05, C-12).');

            return self::SUCCESS;
        }

        $this->components->info(sprintf('%d membership(s) marked Expired.', $expiry->run()));

        return self::SUCCESS;
    }
}
