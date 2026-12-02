<?php

namespace App\Console\Commands;

use App\Models\FileUpload;
use App\Services\Membership\MemberExportService;
use App\Services\Membership\MemberImporter;
use App\Services\Voters\VoterListExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes temporary personal-data files: exports, and import files that were
 * never confirmed, older than a day (confirmed but never run: a week).
 */
class PruneMemberFilesCommand extends Command
{
    protected $signature = 'eams:member-files:prune';

    protected $description = 'Delete member exports and unconfirmed import files older than a day';

    public function handle(): int
    {
        $count = 0;
        FileUpload::query()
            ->where(fn ($q) => $q
                ->where(fn ($day) => $day->whereIn('purpose', [MemberExportService::PURPOSE, MemberImporter::PURPOSE, VoterListExportService::PURPOSE])->where('created_at', '<', now()->subDay()))
                // Confirmed, but the queue never ran it.
                ->orWhere(fn ($week) => $week->where('purpose', MemberImporter::PURPOSE_CONFIRMED)->where('created_at', '<', now()->subWeek())))
            ->get()
            ->each(function (FileUpload $upload) use (&$count): void {
                Storage::disk($upload->disk)->delete($upload->path);
                $upload->forceDelete();
                $count++;
            });

        // Left behind only when an export was interrupted.
        foreach (File::isDirectory($temporary = (string) config('excel.temporary_files.local_path')) ? File::files($temporary) : [] as $file) {
            if ($file->getMTime() < now()->subDay()->getTimestamp()) {
                File::delete($file->getPathname());
                $count++;
            }
        }

        $this->components->info("{$count} file(s) deleted.");

        return self::SUCCESS;
    }
}
