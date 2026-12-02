<?php

namespace App\Console\Commands;

use App\Services\Approvals\ApprovalService;
use Illuminate\Console\Command;

/**
 * Marks undecided approval requests Expired after their time limit (none
 * until EAMS_APPROVAL_EXPIRES_AFTER_HOURS is set, BD-49). An overdue request
 * can never be approved, even before this runs.
 */
class ExpireApprovalsCommand extends Command
{
    protected $signature = 'eams:approvals:expire';

    protected $description = 'Mark overdue two-person approval requests as expired';

    public function handle(ApprovalService $approvals): int
    {
        $this->components->info(sprintf('%d request(s) expired.', $approvals->expireOverdue()));

        return self::SUCCESS;
    }
}
