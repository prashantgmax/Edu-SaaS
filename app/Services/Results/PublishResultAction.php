<?php

namespace App\Services\Results;

use App\Enums\ElectionStatus;
use App\Jobs\NotifyResultPublished;
use App\Models\Election;
use App\Models\ElectionResult;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use Illuminate\Database\Eloquent\Model;

/**
 * Result publication (SRS §12), on or after the Result Date (SRS §8.1), of
 * the approved result, by two people. Afterwards the result cannot change.
 */
final class PublishResultAction extends ResultAction implements ApprovableAction
{
    public const KEY = 'result_publish';

    public function __construct(private readonly ResultService $results, private readonly ElectionLifecycle $lifecycle, private readonly AuditLogger $audit) {}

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
        } elseif (! ResultService::isVerified($election) || ! ApproveResultAction::isApproved($election)) {
            $blockers[] = 'election_results.blockers.not_approved';
        }
        if (ResultService::pendingContests($election) !== []) {
            $blockers[] = 'election_results.blockers.pending_decision';
        }
        if ($election->result_at === null || now() < $election->result_at) {
            $blockers[] = 'election_results.blockers.before_result_date';
        }

        return array_values(array_unique($blockers));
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

        return ['status' => ElectionStatus::ResultPublished->value, 'result_digest' => ResultService::resultDigest($subject)];
    }

    public function changes(array $before, array $proposed): array
    {
        return [
            ['label' => __('admin.elections.status'), 'old' => ElectionStatus::tryFrom((string) ($before['status'] ?? ''))?->label(), 'new' => ElectionStatus::ResultPublished->label()],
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

        foreach (ElectionResult::query()->where('election_id', $subject->getKey())->lockForUpdate()->get() as $row) {
            $row->forceFill(['published_at' => now()])->save();
        }
        $this->lifecycle->transition($subject, ElectionStatus::ResultPublished, $by, $context->reason,
            $context->request === null ? [] : ['approval_request_id' => $context->request->getKey()], $context);
        $this->results->log($subject, ResultService::PUBLICATION, $proposed['result_digest'], ['approval_request_id' => $context->request?->getKey()], $by);
        $this->audit->record('results', 'results.published', $subject, new: ['result_digest' => $proposed['result_digest']], reason: $context->reason, electionId: $subject->getKey(), actor: $by);

        NotifyResultPublished::dispatch($subject->getKey())->afterCommit();
    }
}
