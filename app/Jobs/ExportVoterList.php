<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\VoterListVersion;
use App\Services\Voters\VoterListExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Large voter list export. Permission and scope are checked again when the
 * job runs.
 */
class ExportVoterList implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $versionId, public readonly int $userId, public readonly string $format, public readonly string $scope, public readonly string $locale) {}

    public function handle(VoterListExportService $exports): void
    {
        $user = User::query()->find($this->userId);
        $version = VoterListVersion::query()->with('election')->find($this->versionId);
        if ($user === null || $version === null || ! $user->can('exportVoters', $version->election)) {
            return;
        }

        $exports->store($version, $user, $this->format, $this->scope, $exports->build($version, $user, $this->format, $this->scope, $this->locale));
    }
}
