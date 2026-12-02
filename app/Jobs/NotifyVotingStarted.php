<?php

namespace App\Jobs;

use App\Models\AdminActivityLog;
use App\Models\Election;
use App\Models\Member;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Notifications\Voting\VotingStarted;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * SRS §13 "Voting Started" to everybody on the frozen voter list with an
 * active account (interim, BD-66). Once per election: the audit entry is the
 * marker. Each message is queued on its own; throttling: Phase 20.
 */
class NotifyVotingStarted implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $electionId) {}

    public function handle(AuditLogger $audit): void
    {
        $election = DB::transaction(function () use ($audit): ?Election {
            $locked = Election::query()->whereKey($this->electionId)->lockForUpdate()->first();
            if ($locked === null || ! ElectionLifecycle::votingOpen($locked) || self::wasSent($locked->getKey())) {
                return null;
            }
            $audit->record('voting', 'voting.started_notified', $locked, new: ['recipients' => $this->recipients()->count()], electionId: $locked->getKey());

            return $locked;
        });

        if ($election === null) {
            return;
        }

        $this->recipients()->chunkById(200, function ($users) use ($election): void {
            foreach ($users as $user) {
                $user->notify(new VotingStarted($election));
            }
        });
    }

    public static function wasSent(int $electionId): bool
    {
        return AdminActivityLog::query()->where('action', 'voting.started_notified')->where('election_id', $electionId)->exists();
    }

    /**
     * @return Builder<User>
     */
    private function recipients(): Builder
    {
        $list = VoterListVersion::query()->where('election_id', $this->electionId)->where('status', VoterListVersion::STATUS_FROZEN)->select('id');
        $members = VoterEligibility::query()->whereIn('voter_list_version_id', $list)->where('is_eligible', true)->select('member_id');

        return User::query()
            ->where('account_status', User::STATUS_ACTIVE)
            ->whereNull('role_id')
            ->whereIn('id', Member::query()->whereIn('id', $members)->select('user_id'));
    }
}
