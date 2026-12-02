<?php

namespace App\Jobs;

use App\Models\FileUpload;
use App\Models\User;
use App\Services\Membership\MemberImporter;
use App\Services\Membership\MemberImportFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Confirmed member import. Re-checks the permission and the whole file; the
 * outcome is in the audit log (members.imported / members.import_refused).
 */
class ImportMembers implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $fileUploadId, public readonly int $userId) {}

    public function handle(MemberImporter $importer): void
    {
        $upload = FileUpload::query()->where('purpose', MemberImporter::PURPOSE_CONFIRMED)->find($this->fileUploadId);
        $user = User::query()->find($this->userId);
        if ($upload === null) {
            return;
        }
        if ($user === null || ! $user->hasPermission('members.import')) {
            $importer->discard($upload);

            return;
        }

        try {
            $importer->import($upload, $user);
        } catch (MemberImportFailed) {
            // Recorded by the importer; nothing was imported.
        }
    }
}
