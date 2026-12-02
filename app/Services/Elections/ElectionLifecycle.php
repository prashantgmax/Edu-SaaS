<?php

namespace App\Services\Elections;

use App\Enums\ElectionStatus;
use App\Enums\NominationStatus;
use App\Enums\PaymentStatus;
use App\Jobs\NotifyVotingStarted;
use App\Models\Election;
use App\Models\ElectionStatusHistory;
use App\Models\Nomination;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Services\Nominations\NominationReviewService;
use App\Services\Voters\VoterListService;
use App\Services\Voting\Ballot\BallotBoxSealService;
use App\Services\Voting\BallotBoxCheck;
use App\Services\Voting\SecrecyCheck;
use App\Support\Elections\ElectionSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only way an election changes status (roadmap Phase 13, proposed
 * lifecycle). One step at a time, forward only; cancellation and
 * postponement are undecided (BD-28) and do not exist.
 *
 * Time-driven steps use server time and the published schedule. Nothing may
 * rely on the scheduler alone: deadlines are also checked where they matter
 * (nominationsOpen() / votingOpen()).
 */
final class ElectionLifecycle
{
    /** Steps that only an approved action (SRS §14) may make. */
    private const NEEDS_APPROVAL = [
        'published' => PublishElectionAction::KEY,
        'final_candidates_published' => PublishFinalCandidatesAction::KEY,
        'result_published' => \App\Services\Results\PublishResultAction::KEY,
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly BallotBoxSealService $seals,
        private readonly BallotBoxCheck $boxes,
    ) {}

    public static function next(ElectionStatus $status): ?ElectionStatus
    {
        $cases = ElectionStatus::cases();
        $position = array_search($status, $cases, true);

        return $cases[$position + 1] ?? null;
    }

    /**
     * Callers hold the election row lock (SELECT … FOR UPDATE) inside their
     * transaction.
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws InvalidElectionTransition
     */
    public function transition(Election $locked, ElectionStatus $to, ?User $by, ?string $reason = null, array $metadata = [], ?ApprovalContext $approval = null): void
    {
        $from = $locked->status;
        $action = self::NEEDS_APPROVAL[$to->value] ?? null;
        if (self::next($from) !== $to || ($action !== null && ! self::isApproved($action, $locked, $approval))
            || ($to === ElectionStatus::WithdrawalPeriod && self::scrutinyBlockers($locked) !== [])) {
            throw new InvalidElectionTransition($from, $to);
        }

        $locked->forceFill(['status' => $to] + ($to === ElectionStatus::Published ? ['published_at' => now()] : []))->save();

        (new ElectionStatusHistory)->forceFill([
            'election_id' => $locked->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by_user_id' => $by?->getKey(),
            'changed_at' => now(),
            'metadata' => $metadata === [] ? null : $metadata,
        ])->save();

        $this->audit->record('elections', 'election.status_changed', $locked,
            old: ['status' => $from->value], new: ['status' => $to->value] + $metadata,
            reason: $reason, electionId: $locked->getKey(), actor: $by);

        if ($to === ElectionStatus::VotingClosed) {
            $this->sealBallotBoxes($locked, $by);
        }
    }

    /**
     * Apply every time-driven step that is due. Safe to run any number of
     * times; after an outage the missed steps are made one by one.
     *
     * @return list<ElectionStatus> statuses reached
     */
    public function advance(Election $election): array
    {
        $reached = DB::transaction(function () use ($election): array {
            $locked = Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
            $reached = [];

            while (($step = $this->due($locked)) !== null) {
                [$to, $field] = $step;
                $this->transition($locked, $to, null, null, ['scheduled_at' => CarbonImmutable::instance($locked->getAttribute($field))->toIso8601ZuluString()]);
                $reached[] = $to;
            }

            return $reached;
        });

        if (in_array(ElectionStatus::VotingClosed, $reached, true)) {
            $this->reportBallotBoxProblems($election);
        }
        if (in_array(ElectionStatus::VotingOpen, $reached, true)) {
            $this->announceVoting($election);
        }

        return $reached;
    }

    /**
     * Advance every announced election that is not over.
     *
     * @return int steps made
     */
    public function advanceAll(): int
    {
        return Election::query()
            ->whereIn('status', [ElectionStatus::Published, ElectionStatus::NominationOpen, ElectionStatus::NominationClosed, ElectionStatus::FinalCandidatesPublished, ElectionStatus::VotingOpen])
            ->orderBy('id')->get()
            ->sum(function (Election $election): int {
                try {
                    return count($this->advance($election));
                } catch (Throwable $e) {
                    report($e); // one election must not stop the others

                    return 0;
                }
            });
    }

    /**
     * Server time decides, not the status the scheduler last wrote.
     */
    public static function nominationsOpen(Election $election): bool
    {
        return in_array($election->status, [ElectionStatus::Published, ElectionStatus::NominationOpen], true)
            && self::within($election->nomination_starts_at, $election->nomination_ends_at);
    }

    public static function votingOpen(Election $election): bool
    {
        return $election->status === ElectionStatus::VotingOpen
            && self::within($election->voting_starts_at, $election->voting_ends_at);
    }

    /**
     * Nominations are reviewed and decided from the Scrutiny Date until
     * scrutiny is completed (BD-57, interim).
     */
    public static function scrutinyOpen(Election $election): bool
    {
        return $election->status->reached(ElectionStatus::Published)
            && ! $election->status->reached(ElectionStatus::WithdrawalPeriod)
            && $election->scrutiny_at !== null && now() >= $election->scrutiny_at;
    }

    /**
     * Candidates may withdraw until the Withdrawal Date (SRS §8.1, BD-16).
     */
    public static function withdrawalOpen(Election $election): bool
    {
        return $election->status->reached(ElectionStatus::Published)
            && ! $election->status->reached(ElectionStatus::FinalCandidatesPublished)
            && $election->withdrawal_ends_at !== null && now() < $election->withdrawal_ends_at;
    }

    /**
     * What is missing before scrutiny can be completed.
     *
     * @return list<string>
     */
    public static function scrutinyBlockers(Election $election): array
    {
        $blockers = [];
        if ($election->status !== ElectionStatus::Scrutiny) {
            $blockers[] = 'candidates.blockers.not_in_scrutiny';
        }
        if (Nomination::query()->where('election_id', $election->getKey())->whereIn('status', NominationReviewService::OPEN)->exists()) {
            $blockers[] = 'candidates.blockers.open_nominations';
        }
        // A fee that can still be confirmed in time would submit another nomination.
        if (PaymentTransaction::query()->where('purpose', PaymentTransaction::PURPOSE_NOMINATION_FEE)
            ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])
            ->where(fn ($order) => $order->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where('payable_type', (new Nomination)->getMorphClass())
            ->whereIn('payable_id', Nomination::query()->where('election_id', $election->getKey())->where('status', NominationStatus::PaymentPending)->select('id'))->exists()) {
            $blockers[] = 'candidates.blockers.payments_open';
        }

        return $blockers;
    }

    /**
     * Every nomination is decided: Scrutiny → Withdrawal Period. A person
     * decides this; it is not made by the schedule.
     *
     * @throws AdminActionDenied
     */
    public function completeScrutiny(Election $election, User $by): void
    {
        $this->advance($election); // the scheduler may be late

        DB::transaction(function () use ($election, $by): void {
            $locked = Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
            $blockers = self::scrutinyBlockers($locked);
            if ($blockers !== []) {
                throw new AdminActionDenied($blockers[0]);
            }

            $this->transition($locked, ElectionStatus::WithdrawalPeriod, $by);
        });
    }

    /**
     * What is missing before voting can open (SRS §10: only a frozen voter
     * list; every post has candidates on the ballot).
     *
     * @return list<string>
     */
    public static function votingBlockers(Election $election): array
    {
        $blockers = [];
        $list = VoterListVersion::query()->where('election_id', $election->getKey())->where('status', VoterListVersion::STATUS_FROZEN)->first();
        if ($list === null) {
            $blockers[] = 'elections.blockers.no_frozen_list';
        } elseif (! VoterListService::isIntact($list)) {
            $blockers[] = 'elections.blockers.list_changed';
        }
        if ($election->positions()->whereDoesntHave('ballotOptions')->exists() || ! $election->positions()->exists()) {
            $blockers[] = 'elections.blockers.no_ballot';
        }
        if (ElectionSchedule::problems(ElectionSchedule::of($election)) !== [] || ElectionSchedule::missing($election) !== []) {
            $blockers[] = 'elections.blockers.schedule';
        }
        if (app()->isProduction() && ! app(SecrecyCheck::class)->passes()) {
            $blockers[] = 'elections.blockers.secrecy';
        }

        return $blockers;
    }

    /**
     * Closing voting and sealing the ballot boxes is one step: no vote can be
     * cast between them. The audit trail gets numbers and check values only.
     */
    private function sealBallotBoxes(Election $locked, ?User $by): void
    {
        foreach ($this->seals->seal($locked) as $seal) {
            $this->audit->record('voting', 'ballot_box.sealed', $locked,
                new: ['contest_id' => $seal->election_position_id, 'count' => $seal->ballot_count, 'digest' => $seal->digest, 'algorithm' => $seal->algorithm],
                electionId: $locked->getKey(), actor: $by);
        }
    }

    /**
     * SRS §13 "Voting Started". Voting is open whether or not this works.
     */
    private function announceVoting(Election $election): void
    {
        try {
            NotifyVotingStarted::dispatch($election->getKey());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Voting stays closed whatever is found; a person has to look at it.
     */
    private function reportBallotBoxProblems(Election $election): void
    {
        try {
            $problems = $this->boxes->problems($election);
        } catch (Throwable $e) {
            report($e);
            $problems = [['problems' => ['check_failed']]];
        }

        if ($problems !== []) {
            Log::channel('election')->critical('A ballot box does not pass its integrity check.', ['election_id' => $election->getKey(), 'contests' => $problems]);
        }
    }

    /**
     * The approval is for this very action on this very election.
     */
    private static function isApproved(string $action, Election $election, ?ApprovalContext $approval): bool
    {
        return $approval?->actionKey === $action
            && ($approval->request === null || ($approval->request->subject_type === $election->getMorphClass() && $approval->request->subject_id === $election->getKey()));
    }

    /**
     * @return array{0: ElectionStatus, 1: string}|null next status and the date that makes it due
     */
    private function due(Election $election): ?array
    {
        $step = match ($election->status) {
            ElectionStatus::Published => [ElectionStatus::NominationOpen, 'nomination_starts_at'],
            ElectionStatus::NominationOpen => [ElectionStatus::NominationClosed, 'nomination_ends_at'],
            ElectionStatus::NominationClosed => [ElectionStatus::Scrutiny, 'scrutiny_at'],
            // Scrutiny → withdrawal → final candidates are decisions: completeScrutiny(), PublishFinalCandidatesAction.
            ElectionStatus::FinalCandidatesPublished => [ElectionStatus::VotingOpen, 'voting_starts_at'],
            ElectionStatus::VotingOpen => [ElectionStatus::VotingClosed, 'voting_ends_at'],
            default => null,
        };

        if ($step === null || $election->getAttribute($step[1]) === null || $election->getAttribute($step[1])->isFuture()) {
            return null;
        }

        if ($step[0] === ElectionStatus::VotingOpen && ! $this->mayOpenVoting($election)) {
            return null;
        }

        return $step;
    }

    /**
     * Voting never opens unprepared, and never after its own end.
     */
    private function mayOpenVoting(Election $election): bool
    {
        $blockers = self::votingBlockers($election);
        if (! $election->voting_ends_at?->isFuture()) {
            $blockers[] = 'elections.blockers.voting_over';
        }
        if ($blockers === []) {
            return true;
        }

        if (Cache::add('election-voting-blocked:'.$election->getKey(), true, 3600)) {
            Log::channel('election')->critical('Voting could not be opened at its start time.', ['election_id' => $election->getKey(), 'blockers' => $blockers]);
        }

        return false;
    }

    private static function within(?\DateTimeInterface $from, ?\DateTimeInterface $to): bool
    {
        $now = now();

        return $from !== null && $to !== null && $now >= $from && $now < $to;
    }
}
