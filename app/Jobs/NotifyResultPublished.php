<?php

namespace App\Jobs;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Elections\ResultPublished;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * SRS §13 "Result Published" to every Approved member with an active account
 * (interim, BD-68, as the announcement, BD-50). Once per election: the audit
 * entry is the marker. Each message is queued on its own.
 */
class NotifyResultPublished implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $electionId) {}

    public function handle(AuditLogger $audit): void
    {
        $election = DB::transaction(function () use ($audit): ?Election {
            $locked = Election::query()->whereKey($this->electionId)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== ElectionStatus::ResultPublished || self::wasSent($locked->getKey())) {
                return null;
            }
            $audit->record('results', 'results.published_notified', $locked, new: ['recipients' => $this->recipients()->count()], electionId: $locked->getKey());

            return $locked;
        });

        if ($election === null) {
            return;
        }

        $this->recipients()->chunkById(200, function ($users) use ($election): void {
            foreach ($users as $user) {
                $user->notify(new ResultPublished($election));
            }
        });
    }

    public static function wasSent(int $electionId): bool
    {
        return AdminActivityLog::query()->where('action', 'results.published_notified')->where('election_id', $electionId)->exists();
    }

    /**
     * @return Builder<User>
     */
    private function recipients(): Builder
    {
        return User::query()
            ->where('account_status', User::STATUS_ACTIVE)
            ->whereNull('role_id')
            ->whereIn('id', Member::query()->where('status', MembershipStatus::Approved)->select('user_id'));
    }
}
