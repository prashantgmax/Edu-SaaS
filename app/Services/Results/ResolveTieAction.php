<?php

namespace App\Services\Results;

use App\Enums\ElectionStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionResult;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Support\Elections\ElectionRules;
use Illuminate\Database\Eloquent\Model;

/**
 * Authorized decision of a tie, or of a post without votes (SRS §12
 * "Predefined Tie-Breaking Rules", BD-26, BD-69). Nothing is decided by the
 * system: one person proposes who is elected among the candidates concerned,
 * as the adopted rule says, and a second person approves.
 */
final class ResolveTieAction extends ResultAction implements ApprovableAction
{
    public const KEY = 'tie_resolve';

    public function __construct(private readonly ResultService $results, private readonly AuditLogger $audit) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function validate(Model $subject, array $proposed): array
    {
        /** @var Election $subject */
        if ($subject->status !== ElectionStatus::Counting) {
            throw new AdminActionDenied('election_results.blockers.not_counting');
        }

        $contestId = (int) ($proposed['contest'] ?? 0);
        if (! in_array($contestId, ResultService::pendingContests($subject), true)) {
            throw new AdminActionDenied('election_results.errors.no_tie');
        }

        $contest = ElectionPosition::query()->where('election_id', $subject->getKey())->findOrFail($contestId);
        $rows = ElectionResult::query()->where('election_position_id', $contestId)->get();
        $pending = $rows->where('tie_status', ElectionResult::TIE_PENDING)->pluck('candidate_id')->map(fn ($id): int => (int) $id)->all();
        $chosen = array_values(array_unique(array_map('intval', array_filter((array) ($proposed['winners'] ?? []), 'is_numeric'))));
        sort($chosen);

        $open = ResultCalculator::openSeats($rows->map(fn (ElectionResult $r): array => ['is_winner' => $r->is_winner, 'tie_status' => $r->tie_status])->all(), (int) $contest->seats);
        if (count($chosen) !== $open || array_diff($chosen, $pending) !== []) {
            throw new AdminActionDenied('election_results.errors.tie_choice');
        }

        return ['contest' => $contestId, 'winners' => $chosen, 'rule' => ElectionRules::value($subject, ElectionRules::TIE_BREAKING)];
    }

    public function changes(array $before, array $proposed): array
    {
        $names = Candidate::query()->with('nomination')->whereIn('id', (array) ($proposed['winners'] ?? []))->get()
            ->map(fn ($c): string => (string) $c->nomination?->snapshot_member_name)->implode(', ');

        return [
            ...$this->resultLines($before, [(int) ($proposed['contest'] ?? 0)]),
            ['label' => __('election_results.tie.rule'), 'old' => null, 'new' => filled($proposed['rule'] ?? null) ? (string) $proposed['rule'] : __('election_results.tie.no_rule')],
            ['label' => __('election_results.tie.elected'), 'old' => null, 'new' => $names],
        ];
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var Election $subject */
        $contestId = (int) $proposed['contest'];
        foreach (ElectionResult::query()->where('election_position_id', $contestId)->where('tie_status', ElectionResult::TIE_PENDING)->lockForUpdate()->get() as $row) {
            $row->forceFill(['is_winner' => in_array((int) $row->candidate_id, (array) $proposed['winners'], true), 'tie_status' => ElectionResult::TIE_RESOLVED])->save();
        }

        $by = $context->checker ?? $context->maker;
        $details = ['winners' => $proposed['winners'], 'rule' => $proposed['rule'], 'reason' => $context->reason, 'approval_request_id' => $context->request?->getKey()];
        $this->results->log($subject, ResultService::TIE_RESOLUTION, ResultService::resultDigest($subject), $details, $by, $contestId);
        $this->audit->record('results', 'results.tie_resolved', $subject, new: ['contest_id' => $contestId] + $details, reason: $context->reason, electionId: $subject->getKey(), actor: $by);
    }
}
