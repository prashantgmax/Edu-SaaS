<?php

namespace App\Services\Nominations;

use App\Enums\NominationStatus;
use App\Enums\PaymentStatus;
use App\Models\AdminActivityLog;
use App\Models\AdminAssignment;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationPayment;
use App\Models\User;
use App\Notifications\Nominations\NominationDecision;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Scrutiny of nominations (SRS §9.2 steps 6–7, §9.3; roadmap Phase 15).
 *
 *  - Submitted → Under Review → Approved or Rejected (reason mandatory).
 *  - From the Scrutiny Date on, by server time, until scrutiny is completed.
 *  - Checking the documents and deciding are separate steps with separate
 *    permissions (C-06); one person may hold both.
 *  - Approval creates the candidate. Decisions are final (BD-55).
 *
 * Authorization (permission + assignment) is NominationPolicy's job. Lock
 * order everywhere: election (shared), nomination, member.
 */
final class NominationReviewService
{
    /** Audit action that records a document check; the latest one counts. */
    public const CHECK_ACTION = 'nomination.documents_checked';

    /** Nominations that still need a decision. */
    public const OPEN = [NominationStatus::Submitted, NominationStatus::UnderReview];

    private const ATTEMPTS = 3;

    public function __construct(
        private readonly NominationStatusMachine $status,
        private readonly AssignmentService $assignments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Hand a nomination to a Verification Officer (view and check documents).
     *
     * @throws AdminActionDenied
     */
    public function assign(Nomination $nomination, User $officer, User $actor): AdminAssignment
    {
        return DB::transaction(function () use ($nomination, $officer, $actor): AdminAssignment {
            [$locked] = $this->lock($nomination);
            if (! in_array($locked->status, self::OPEN, true)) {
                throw new AdminActionDenied('nominations.review.errors.not_open');
            }

            return $this->assignments->assignVerificationTask($locked, AdminAssignment::TYPE_NOMINATION_REVIEW, $officer, $actor);
        }, self::ATTEMPTS);
    }

    /**
     * @throws AdminActionDenied
     */
    public function start(Nomination $nomination, User $actor): void
    {
        DB::transaction(function () use ($nomination, $actor): void {
            [$locked, $election] = $this->lock($nomination);
            if ($locked->status !== NominationStatus::Submitted) {
                throw new AdminActionDenied('nominations.review.errors.not_open');
            }
            $this->assertScrutiny($election);

            $this->status->transition($locked, NominationStatus::UnderReview, $actor);
            $this->record('nomination.review_started', $locked, $actor, NominationStatus::Submitted);
        }, self::ATTEMPTS);
    }

    /**
     * Record whether the documents are in order. Kept in the audit trail; the
     * latest check counts.
     *
     * @throws AdminActionDenied
     */
    public function checkDocuments(Nomination $nomination, bool $inOrder, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($nomination, $inOrder, $note, $actor): void {
            [$locked, $election] = $this->lock($nomination);
            $this->assertUnderReview($locked);
            $this->assertScrutiny($election);

            $note = $note === null || trim($note) === '' ? null : trim($note);
            $this->audit->record('nominations', self::CHECK_ACTION, $locked, new: ['in_order' => $inOrder], reason: $note, electionId: $locked->election_id, actor: $actor);
        }, self::ATTEMPTS);
    }

    public static function latestCheck(Nomination $nomination): ?AdminActivityLog
    {
        return AdminActivityLog::query()->where('action', self::CHECK_ACTION)
            ->where('subject_type', $nomination->getMorphClass())->where('subject_id', $nomination->getKey())
            ->latest('id')->first();
    }

    /**
     * Why the nomination cannot be approved (translation keys).
     *
     * @return list<string>
     */
    public static function approvalBlockers(Nomination $nomination, Election $election): array
    {
        $blockers = [];

        if ($nomination->status !== NominationStatus::UnderReview) {
            $blockers[] = 'nominations.review.blockers.not_under_review';
        }
        if (! ElectionLifecycle::scrutinyOpen($election)) {
            $blockers[] = 'nominations.review.blockers.not_in_scrutiny';
        }
        if (config('elections.scrutiny.approval_requires_checked_documents', true) !== false
            && (self::latestCheck($nomination)?->new_value['in_order'] ?? null) !== true) {
            $blockers[] = 'nominations.review.blockers.documents_not_checked';
        }
        if (! NominationService::isEligibleMember($nomination->member()->firstOrFail())) {
            $blockers[] = 'nominations.review.blockers.member_not_eligible';
        }
        if (! self::feeSettled($nomination)) {
            $blockers[] = 'nominations.review.blockers.fee_not_confirmed';
        }

        return $blockers;
    }

    /**
     * No fee, or the payment that submitted the nomination still stands (a
     * refunded one no longer counts).
     */
    public static function feeSettled(Nomination $nomination): bool
    {
        return Money::isZero((string) ($nomination->fee_amount ?? '0'))
            || NominationPayment::query()->where('nomination_id', $nomination->getKey())
                ->whereHas('paymentTransaction', fn ($payment) => $payment->where('status', PaymentStatus::Paid))->exists();
    }

    /**
     * @throws AdminActionDenied
     */
    public function approve(Nomination $nomination, User $actor): Candidate
    {
        return DB::transaction(function () use ($nomination, $actor): Candidate {
            [$locked, $election] = $this->lock($nomination);
            Member::query()->whereKey($locked->member_id)->sharedLock()->firstOrFail();

            $blockers = self::approvalBlockers($locked, $election);
            if ($blockers !== []) {
                throw new AdminActionDenied($blockers[0]);
            }

            $this->decide($locked, NominationStatus::Approved, null, $actor);

            $candidate = (new Candidate)->forceFill([
                'election_id' => $locked->election_id,
                'election_position_id' => $locked->election_position_id,
                'member_id' => $locked->member_id,
                'nomination_id' => $locked->getKey(),
                'status' => Candidate::STATUS_APPROVED,
            ]);
            $candidate->save();

            $this->record('nomination.approved', $locked, $actor, NominationStatus::UnderReview, ['candidate_id' => $candidate->getKey()]);

            return $candidate;
        }, self::ATTEMPTS);
    }

    /**
     * @throws AdminActionDenied
     */
    public function reject(Nomination $nomination, string $reason, User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AdminActionDenied('nominations.review.errors.reason_required');
        }

        DB::transaction(function () use ($nomination, $reason, $actor): void {
            [$locked, $election] = $this->lock($nomination);
            $this->assertUnderReview($locked);
            $this->assertScrutiny($election);

            $locked->forceFill(['rejection_reason' => $reason]);
            $this->decide($locked, NominationStatus::Rejected, $reason, $actor);
            $this->record('nomination.rejected', $locked, $actor, NominationStatus::UnderReview, [], $reason);
        }, self::ATTEMPTS);
    }

    private function decide(Nomination $locked, NominationStatus $to, ?string $reason, User $actor): void
    {
        $locked->forceFill(['decided_at' => now(), 'decided_by_user_id' => $actor->getKey()]);
        $this->status->transition($locked, $to, $actor, $reason);
        // The task is done: the reviewing officer's access ends.
        $this->assignments->closeTasks($locked, AdminAssignment::TYPE_NOMINATION_REVIEW, $actor, 'decided');

        $id = $locked->getKey();
        DB::afterCommit(function () use ($id, $reason): void {
            $nomination = Nomination::query()->with('member.user')->find($id);
            $nomination?->member?->user?->notify(new NominationDecision($nomination, $reason));
        });
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(string $action, Nomination $locked, User $actor, NominationStatus $from, array $details = [], ?string $reason = null): void
    {
        $this->audit->record('nominations', $action, $locked,
            old: ['status' => $from->value],
            new: ['status' => $locked->status->value, 'nomination_number' => $locked->nomination_id] + $details,
            reason: $reason, electionId: $locked->election_id, actor: $actor);
    }

    /**
     * @return array{0: Nomination, 1: Election}
     */
    private function lock(Nomination $nomination): array
    {
        $election = Election::query()->whereKey($nomination->election_id)->sharedLock()->firstOrFail();

        return [Nomination::query()->whereKey($nomination->getKey())->lockForUpdate()->firstOrFail(), $election];
    }

    private function assertUnderReview(Nomination $locked): void
    {
        if ($locked->status !== NominationStatus::UnderReview) {
            throw new AdminActionDenied('nominations.review.blockers.not_under_review');
        }
    }

    private function assertScrutiny(Election $election): void
    {
        if (! ElectionLifecycle::scrutinyOpen($election)) {
            throw new AdminActionDenied('nominations.review.blockers.not_in_scrutiny');
        }
    }
}
