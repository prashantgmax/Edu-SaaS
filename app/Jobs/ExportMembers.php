<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Membership\MemberExportService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Large member export. The permission is checked again when the job runs.
 * Encrypted on the queue: the search text can be a mobile number or email.
 */
class ExportMembers implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     */
    public function __construct(public readonly int $userId, public readonly string $format, public readonly array $filters, public readonly string $locale) {}

    public function handle(MemberExportService $exports): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || ! $user->hasPermission('members.export')) {
            return;
        }

        $exports->store($user, $this->format, $exports->build($user, $this->format, $this->filters, $this->locale));
    }
}
