<?php

namespace App\Jobs;

use App\Models\Election;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Voters\VoterListService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Voter list of a large membership. Permission and scope are checked again
 * when the job runs.
 */
class GenerateVoterList implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $electionId, public readonly int $userId) {}

    public function handle(VoterListService $lists): void
    {
        $user = User::query()->find($this->userId);
        $election = Election::query()->find($this->electionId);

        try {
            if ($user === null || $election === null || ! $user->can('generateVoters', $election)) {
                return;
            }
            Cache::forget(self::problemKey($this->electionId));
            $lists->generate($election, $user);
        } catch (AdminActionDenied $e) {
            Cache::put(self::problemKey($this->electionId), $e->messageKey, 86400);
            Log::channel('election')->warning('Voter list not generated.', ['election_id' => $this->electionId, 'reason' => $e->messageKey]);
        } finally {
            Cache::forget(self::runningKey($this->electionId));
        }
    }

    public function failed(?Throwable $e): void
    {
        Cache::forget(self::runningKey($this->electionId));
        Cache::put(self::problemKey($this->electionId), 'voters.errors.generation_failed', 86400);
    }

    public static function runningKey(int $electionId): string
    {
        return 'voter-list-generating:'.$electionId;
    }

    public static function problemKey(int $electionId): string
    {
        return 'voter-list-problem:'.$electionId;
    }
}
