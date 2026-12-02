<?php

namespace App\Jobs;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Elections\ElectionAnnouncement;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SRS §13 "Election Announcement" to every Approved member with an active
 * account (interim, BD-50). Once per election: the audit entry is the marker.
 * Without any channel nothing is sent or marked; it can be sent later.
 * Each message is queued on its own; throttling to provider limits: Phase 20.
 */
class AnnounceElection implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $electionId) {}

    public function handle(AuditLogger $audit): void
    {
        if (! ElectionAnnouncement::possible()) {
            Log::channel('election')->warning('Election not announced: no notification channel is switched on.', ['election_id' => $this->electionId]);

            return;
        }

        $election = DB::transaction(function () use ($audit): ?Election {
            $locked = Election::query()->whereKey($this->electionId)->lockForUpdate()->first();
            if ($locked === null || $locked->status === ElectionStatus::Draft
                || self::wasAnnounced($locked->getKey())) {
                return null;
            }

            $audit->record('elections', 'election.announced', $locked, new: ['recipients' => $this->recipients()->count()], electionId: $locked->getKey());

            return $locked;
        });

        if ($election === null) {
            return;
        }

        $this->recipients()->chunkById(200, function ($users) use ($election): void {
            foreach ($users as $user) {
                $user->notify(new ElectionAnnouncement($election));
            }
        });
    }

    public static function wasAnnounced(int $electionId): bool
    {
        return AdminActivityLog::query()->where('action', 'election.announced')->where('election_id', $electionId)->exists();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    private function recipients()
    {
        return User::query()
            ->where('account_status', User::STATUS_ACTIVE)
            ->whereNull('role_id')
            ->whereIn('id', Member::query()->where('status', MembershipStatus::Approved)->select('user_id'));
    }
}
