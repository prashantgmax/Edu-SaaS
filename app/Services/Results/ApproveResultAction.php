<?php

namespace App\Services\Results;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionResultLog;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Result approval (SRS §12 "Result Verification, Approval and Publication"):
 * the verified result, exactly as it is, by two people.
 */
final class ApproveResultAction extends ResultAction implements ApprovableAction
{
    public const KEY = 'result_approve';

    public function __construct(private readonly ResultService $results, private readonly AuditLogger $audit) {}

    public function key(): string
    {
        return self::KEY;
    }

    /**
     * @return list<string>
     */
    public static function blockers(Election $election): array
    {
        $blockers = [];
        if ($election->status !== ElectionStatus::ResultPendingApproval) {
            $blockers[] = $election->status->reached(ElectionStatus::ResultPublished) ? 'election_results.blockers.published' : 'election_results.blockers.not_verified';
        } elseif (! ResultService::isVerified($election)) {
            $blockers[] = 'election_results.blockers.not_verified';
        }
        if (ResultService::pendingContests($election) !== []) {
            $blockers[] = 'election_results.blockers.pending_decision';
        }
        if (self::isApproved($election)) {
            $blockers[] = 'election_results.blockers.approved';
        }

        return array_values(array_unique($blockers));
    }

    /**
     * The result as it is now was approved.
     */
    public static function isApproved(Election $election): bool
    {
        $digest = ResultService::resultDigest($election);

        return $digest !== null && ElectionResultLog::query()->where('election_id', $election->getKey())->where('action', ResultService::APPROVAL)->where('result_digest', $digest)->exists();
    }

    public function validate(Model $subject, array $proposed): array
    {
        /** @var Election $subject */
        $blockers = self::blockers($subject);
        if ($blockers !== []) {
            throw new AdminActionDenied($blockers[0]);
        }
        if (! $this->results->reproduces($subject)) {
            throw new AdminActionDenied('election_results.errors.not_reproduced');
        }

        return ['result_digest' => ResultService::resultDigest($subject)];
    }

    public function changes(array $before, array $proposed): array
    {
        return [
            ['label' => __('election_results.approval'), 'old' => null, 'new' => __('election_results.approve_note')],
            ...$this->resultLines($before),
            ['label' => __('election_results.digest'), 'old' => null, 'new' => (string) ($proposed['result_digest'] ?? '')],
        ];
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var Election $subject */
        if (! hash_equals((string) $proposed['result_digest'], (string) ResultService::resultDigest($subject))) {
            throw new AdminActionDenied('approvals.errors.stale');
        }
        $by = $context->checker ?? $context->maker;
        $this->results->log($subject, ResultService::APPROVAL, $proposed['result_digest'], ['approval_request_id' => $context->request?->getKey(), 'maker' => $context->maker->getKey()], $by);
        $this->audit->record('results', 'results.approved', $subject, new: ['result_digest' => $proposed['result_digest']], reason: $context->reason, electionId: $subject->getKey(), actor: $by);
    }
}
