<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MemberMembership;
use App\Models\MembershipPayment;
use App\Models\MembershipStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Notifications\Membership\MembershipDecision;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use App\Support\DateTimeDisplay;
use App\Support\Sequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Verification and approval of membership applications (SRS §3, §4.2 steps
 * 5–6, §5; roadmap Phase 8).
 *
 * Authorization (permission + assignment) is decided by MemberPolicy before
 * these methods are called; the rules here are about the application itself.
 * Every action locks the member row, so two administrators can never decide
 * the same application twice.
 *
 * Not in the SRS and therefore absent: automatic approval, "request
 * correction", reopening a rejected application (BD-06).
 */
final class VerificationService
{
    public const MEMBERSHIP_ID_SEQUENCE = 'membership_id';

    public const REVIEW_PENDING = 'pending';

    public const REVIEW_VERIFIED = 'verified';

    public const REVIEW_NOT_ACCEPTED = 'not_accepted';

    public function __construct(
        private readonly MembershipStatusMachine $status,
        private readonly AssignmentService $assignments,
        private readonly AuditLogger $audit,
        private readonly CardService $cards,
    ) {}

    /**
     * Hand an application to a Verification Officer; a Submitted application
     * becomes Pending Verification.
     *
     * @throws AdminActionDenied
     */
    public function assign(Member $member, User $officer, User $actor): AdminAssignment
    {
        return DB::transaction(function () use ($member, $officer, $actor): AdminAssignment {
            $locked = $this->lockUndecided($member);
            $assignment = $this->assignments->assignVerificationTask($locked, AdminAssignment::TYPE_MEMBER_VERIFICATION, $officer, $actor);
            $this->beginVerification($locked, $actor);

            return $assignment;
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function startVerification(Member $member, User $actor): void
    {
        DB::transaction(fn () => $this->beginVerification($this->lockUndecided($member), $actor));
    }

    /**
     * Record the check of one document (profile photo / identity proof).
     *
     * @throws AdminActionDenied
     */
    public function reviewDocument(Member $member, MemberDocument $document, bool $verified, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($member, $document, $verified, $note, $actor): void {
            $locked = $this->lockPending($member);
            $doc = MemberDocument::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();

            if ($doc->member_id !== $locked->getKey() || ! $doc->is_current) {
                throw new AdminActionDenied('verification.errors.document_not_current');
            }

            $before = $doc->review_status;
            $doc->forceFill([
                'review_status' => $verified ? self::REVIEW_VERIFIED : self::REVIEW_NOT_ACCEPTED,
                'reviewed_by_user_id' => $actor->getKey(),
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            $this->audit->record('members', 'member.document_reviewed', $locked,
                old: ['review_status' => $before],
                new: ['review_status' => $doc->review_status, 'document_type' => $doc->document_type, 'document_id' => $doc->getKey()],
                reason: $note, actor: $actor);
        });
    }

    /**
     * Why the application cannot be approved yet (translation keys).
     *
     * @return list<string>
     */
    public function approvalBlockers(Member $member): array
    {
        $blockers = [];

        if ($member->status !== MembershipStatus::PendingVerification) {
            $blockers[] = 'verification.blockers.not_pending';
        }

        if (config('eams.membership.approval_requires_verified_documents', true)) {
            foreach ([MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF] as $type) {
                if ($member->currentDocument($type)?->review_status !== self::REVIEW_VERIFIED) {
                    $blockers[] = "verification.blockers.{$type}_not_verified";
                }
            }
        }

        if ($member->membershipPlan === null) {
            $blockers[] = 'verification.blockers.no_plan';
        } elseif (! $this->feeSettled($member)) {
            $blockers[] = 'verification.blockers.fee_not_confirmed';
        }

        return $blockers;
    }

    /**
     * Approve: Membership ID (concurrency-safe), membership period with the
     * plan snapshot, Digital ID card, history, audit, notification.
     *
     * @throws AdminActionDenied
     */
    public function approve(Member $member, User $actor): MemberMembership
    {
        return DB::transaction(function () use ($member, $actor): MemberMembership {
            $locked = $this->lockPending($member);

            $blockers = $this->approvalBlockers($locked);
            if ($blockers !== []) {
                throw new AdminActionDenied($blockers[0]);
            }

            $payment = $this->submissionPayment($locked);
            $starts = CarbonImmutable::now(DateTimeDisplay::timezone())->startOfDay();
            $plan = $locked->membershipPlan;

            $membership = (new MemberMembership)->forceFill(array_replace($plan->snapshot(), [
                'member_id' => $locked->getKey(),
                'period_type' => 'initial',
                'starts_on' => $starts->toDateString(),
                'expires_on' => self::expiryDate($starts, $plan->validity_months)?->toDateString(),
                'status' => 'active',
                // What was actually charged for this application, even if the
                // plan has been edited since it was submitted.
                'registration_fee' => $payment === null ? '0.00' : (string) $payment->amount,
                'approved_by_user_id' => $actor->getKey(),
            ]));
            $membership->save();

            if ($payment !== null) {
                MembershipPayment::query()->where('payment_transaction_id', $payment->getKey())
                    ->update(['member_membership_id' => $membership->getKey(), 'updated_at' => now()]);
            }

            $membershipId = self::nextMembershipId();
            $locked->forceFill(['membership_id' => $membershipId, 'approved_at' => now()]);
            $this->status->transition($locked, MembershipStatus::Approved, $actor, null, [
                'membership_id' => $membershipId,
                'member_membership_id' => $membership->getKey(),
            ]);

            $this->audit->record('members', 'member.approved', $locked,
                old: ['status' => MembershipStatus::PendingVerification->value],
                new: [
                    'status' => MembershipStatus::Approved->value,
                    'membership_id' => $membershipId,
                    'starts_on' => $starts->toDateString(),
                    'expires_on' => $membership->expires_on?->toDateString(),
                ], actor: $actor);

            $this->cards->issue($locked, $membership, $actor);

            $this->closeAssignments($locked, $actor);
            $this->notifyAfterCommit($locked);

            return $membership;
        }, Sequence::TRANSACTION_ATTEMPTS);
    }

    /**
     * @throws AdminActionDenied
     */
    public function reject(Member $member, ?string $reason, User $actor): void
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        if ($reason === null && config('eams.membership.rejection_reason_required', true)) {
            throw new AdminActionDenied('verification.errors.reason_required');
        }

        DB::transaction(function () use ($member, $reason, $actor): void {
            $locked = $this->lockPending($member);
            $this->status->transition($locked, MembershipStatus::Rejected, $actor, $reason);

            $this->audit->record('members', 'member.rejected', $locked,
                old: ['status' => MembershipStatus::PendingVerification->value],
                new: ['status' => MembershipStatus::Rejected->value], reason: $reason, actor: $actor);

            $this->closeAssignments($locked, $actor);
            $this->notifyAfterCommit($locked, $reason);
        });
    }

    /**
     * Last day of a membership period (inclusive): 12 months from 2026-01-10
     * end on 2027-01-09. Null when the plan defines no validity (C-12).
     */
    public static function expiryDate(CarbonImmutable $starts, ?int $validityMonths): ?CarbonImmutable
    {
        return $validityMonths === null ? null : $starts->addMonthsNoOverflow($validityMonths)->subDay();
    }

    /**
     * The fee as it stood when the application was SUBMITTED: editing a plan
     * later neither blocks an applicant who owed nothing nor waives a fee. A
     * payment that has since been refunded no longer counts.
     */
    public function feeSettled(Member $member): bool
    {
        return $this->submissionOwedNothing($member) || RegistrationPayment::paidTransaction($member) !== null;
    }

    private function submissionOwedNothing(Member $member): bool
    {
        $submitted = MembershipStatusHistory::query()
            ->where('member_id', $member->getKey())
            ->where('to_status', MembershipStatus::Submitted)
            ->latest('id')
            ->first();

        return ($submitted?->metadata['payment'] ?? null) === RegistrationPayment::NOT_REQUIRED;
    }

    private function submissionPayment(Member $member): ?PaymentTransaction
    {
        return $this->submissionOwedNothing($member) ? null : RegistrationPayment::paidTransaction($member);
    }

    private static function nextMembershipId(): string
    {
        $prefix = strtoupper((string) config('eams.membership.id_prefix', 'MEM'));
        $number = str_pad((string) Sequence::next(self::MEMBERSHIP_ID_SEQUENCE), max(1, (int) config('eams.membership.id_digits', 6)), '0', STR_PAD_LEFT);

        return $prefix === '' ? $number : $prefix.'-'.$number;
    }

    private function beginVerification(Member $locked, User $actor): void
    {
        if ($locked->status !== MembershipStatus::Submitted) {
            return;
        }

        $this->status->transition($locked, MembershipStatus::PendingVerification, $actor);
        $this->audit->record('members', 'member.verification_started', $locked,
            old: ['status' => MembershipStatus::Submitted->value],
            new: ['status' => MembershipStatus::PendingVerification->value], actor: $actor);
    }

    /**
     * The task is done: the officer's access to this applicant's documents ends.
     */
    private function closeAssignments(Member $locked, User $actor): void
    {
        AdminAssignment::query()
            ->where('assignment_type', AdminAssignment::TYPE_MEMBER_VERIFICATION)
            ->where('subject_type', $locked->getMorphClass())
            ->where('subject_id', $locked->getKey())
            ->whereNull('revoked_at')
            ->get()
            ->each(fn (AdminAssignment $assignment) => $this->assignments->revoke($assignment, $actor, 'decided'));
    }

    private function notifyAfterCommit(Member $locked, ?string $reason = null): void
    {
        $memberId = $locked->getKey();
        DB::afterCommit(function () use ($memberId, $reason): void {
            $member = Member::query()->with('user')->find($memberId);
            $member?->user?->notify(new MembershipDecision($member, $reason));
        });
    }

    /**
     * @throws AdminActionDenied
     */
    private function lockUndecided(Member $member): Member
    {
        $locked = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();

        if (! in_array($locked->status, [MembershipStatus::Submitted, MembershipStatus::PendingVerification], true)) {
            throw new AdminActionDenied('verification.errors.not_open');
        }

        return $locked;
    }

    /**
     * @throws AdminActionDenied
     */
    private function lockPending(Member $member): Member
    {
        $locked = $this->lockUndecided($member);

        if ($locked->status !== MembershipStatus::PendingVerification) {
            throw new AdminActionDenied('verification.blockers.not_pending');
        }

        return $locked;
    }
}
