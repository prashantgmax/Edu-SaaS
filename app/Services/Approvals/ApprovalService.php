<?php

namespace App\Services\Approvals;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Two-person approval (SRS §14, roadmap Phase 12): request → another person
 * approves or rejects → only then the action runs.
 *
 *  - Maker and checker are different people (also a MySQL CHECK).
 *  - Both need the action's permission and scope; the checker also needs
 *    approvals.check (BD-49).
 *  - The request keeps a snapshot of the proposed change; it is executed
 *    exactly as approved, or not at all.
 *  - Stale (the subject changed) and expired requests can never run.
 *  - Deciding and executing are one transaction. Lock order everywhere:
 *    subject first, then the request.
 *  - Every step is audited, also on the election's own trail.
 */
final class ApprovalService
{
    public function __construct(
        private readonly ApprovalActions $actions,
        private readonly AssignmentService $assignments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The only way to start an important action. Creates a request, or runs
     * the action at once when no second person is needed (returns null).
     *
     * @param  array<string, mixed>  $proposed
     *
     * @throws AdminActionDenied
     */
    public function submit(string $key, Model $subject, array $proposed, string $reason, User $maker): ?ApprovalRequest
    {
        $action = $this->actions->get($key);
        $reason = $this->text($reason, 'approvals.errors.reason_required');
        if ($subject::class !== $action->subjectClass()) {
            throw new LogicException("Approval action [{$key}] got a ".$subject::class.'.');
        }

        return DB::transaction(function () use ($key, $action, $subject, $proposed, $reason, $maker): ?ApprovalRequest {
            $locked = $this->lock($subject) ?? throw new AdminActionDenied('approvals.errors.subject_missing');
            $electionId = $action->electionId($locked);
            if (! $this->mayAct($maker, $key, $electionId)) {
                throw new AdminActionDenied('approvals.errors.not_allowed');
            }

            $proposed = Fingerprint::normalize($action->validate($locked, $proposed));

            if (! ApprovalActions::requiresSecondPerson($key)) {
                $this->audit->record('approvals', 'approval.not_required', $locked, new: ['action_key' => $key, 'proposed' => $proposed], reason: $reason, electionId: $electionId, actor: $maker);
                $action->execute($locked, $proposed, ApprovalContext::withoutSecondPerson($key, $maker, $reason));

                return null;
            }

            $this->closeOverdue($key, $locked);
            if ($this->pendingFor($key, $locked)->exists()) {
                throw new AdminActionDenied('approvals.errors.already_pending');
            }

            $before = Fingerprint::normalize($action->state($locked));
            $hours = config('approvals.expires_after_hours');
            $request = (new ApprovalRequest)->forceFill([
                'action_key' => $key,
                'subject_type' => $locked->getMorphClass(),
                'subject_id' => $locked->getKey(),
                'election_id' => $electionId,
                'payload' => ['before' => $before, 'proposed' => $proposed],
                'subject_fingerprint' => Fingerprint::of($before),
                'reason' => $reason,
                'status' => ApprovalRequest::STATUS_PENDING,
                'requested_by_user_id' => $maker->getKey(),
                'requested_at' => now(),
                'expires_at' => is_int($hours) && $hours > 0 ? now()->addHours($hours) : null,
            ]);
            $request->save();

            $this->record('approval.requested', $request, $maker, ['proposed' => $proposed, 'expires_at' => $request->expires_at?->toIso8601String()], $reason);

            return $request;
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function approve(ApprovalRequest $request, User $checker, string $comment): void
    {
        $this->decide($request, $checker, $comment, approve: true);
    }

    /**
     * @throws AdminActionDenied
     */
    public function reject(ApprovalRequest $request, User $checker, string $comment): void
    {
        $this->decide($request, $checker, $comment, approve: false);
    }

    /**
     * Holds the permissions and scope, and is not the maker.
     */
    public function mayDecide(User $user, ApprovalRequest $request): bool
    {
        return $request->requested_by_user_id !== $user->getKey()
            && ApprovalActions::isKnown($request->action_key)
            && $user->hasPermission('approvals.check')
            && $this->mayAct($user, $request->action_key, $request->election_id);
    }

    /**
     * The subject as it is now no longer matches the request.
     */
    public function isStale(ApprovalRequest $request, ?Model $subject): bool
    {
        return $subject === null
            || ! $this->actions->has($request->action_key)
            || $subject::class !== $this->actions->get($request->action_key)->subjectClass()
            || ! hash_equals($request->subject_fingerprint, Fingerprint::of($this->actions->get($request->action_key)->state($subject)));
    }

    /**
     * Requests a user may see: everything for a Super Admin; otherwise their
     * own, and (with approvals.check) those of assigned elections.
     *
     * @return Builder<ApprovalRequest>
     */
    public function visibleTo(User $user): Builder
    {
        $query = ApprovalRequest::query();
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('requested_by_user_id', $user->getKey());
            if ($user->hasPermission('approvals.check')) {
                $visible->orWhereIn('election_id', $this->assignments->scopedElections($user)->select('id'));
            }
        });
    }

    /**
     * @return int requests marked expired
     */
    public function expireOverdue(): int
    {
        $count = 0;
        ApprovalRequest::query()->where('status', ApprovalRequest::STATUS_PENDING)
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->orderBy('id')->pluck('id')
            ->each(function (int $id) use (&$count): void {
                $count += (int) DB::transaction(function () use ($id): bool {
                    $locked = ApprovalRequest::query()->whereKey($id)->lockForUpdate()->first();
                    if ($locked === null || $locked->status !== ApprovalRequest::STATUS_PENDING || ! $locked->isOverdue()) {
                        return false;
                    }
                    $this->close($locked, ApprovalRequest::STATUS_EXPIRED, null);

                    return true;
                });
            });

        return $count;
    }

    private function decide(ApprovalRequest $request, User $checker, string $comment, bool $approve): void
    {
        $comment = $this->text($comment, 'approvals.errors.comment_required');
        $request = ApprovalRequest::query()->findOrFail($request->getKey());

        if ($request->requested_by_user_id === $checker->getKey()) {
            $this->record('approval.self_decision_refused', $request, $checker, ['decision' => $approve ? 'approve' : 'reject']);

            throw new AdminActionDenied('approvals.errors.own_request');
        }
        if (! $this->mayDecide($checker, $request)) {
            throw new AdminActionDenied('approvals.errors.not_allowed');
        }
        if (! $this->actions->has($request->action_key)) {
            throw new AdminActionDenied('approvals.errors.unknown_action');
        }

        $action = $this->actions->get($request->action_key);
        $problem = null;
        $executing = false;

        try {
            DB::transaction(function () use ($request, $checker, $comment, $approve, $action, &$problem, &$executing): void {
                $subject = $this->lockSubjectOf($request);
                $locked = ApprovalRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                    $problem = 'approvals.errors.not_pending';

                    return;
                }
                if ($locked->isOverdue()) {
                    $this->close($locked, ApprovalRequest::STATUS_EXPIRED, $checker);
                    $problem = 'approvals.errors.expired';

                    return;
                }
                if ($subject === null || $this->isStale($locked, $subject)) {
                    $this->close($locked, ApprovalRequest::STATUS_STALE, $checker);
                    $problem = 'approvals.errors.stale';

                    return;
                }

                if (! $approve) {
                    $this->mark($locked, ApprovalRequest::STATUS_REJECTED, $checker, $comment);
                    $this->record('approval.rejected', $locked, $checker, [], $comment);

                    return;
                }

                // Somebody who may no longer do this cannot have it done either.
                $maker = User::query()->findOrFail($locked->requested_by_user_id);
                if (! $this->mayAct($maker, $locked->action_key, $action->electionId($subject))) {
                    $problem = 'approvals.errors.maker_not_allowed';

                    return;
                }

                $this->mark($locked, ApprovalRequest::STATUS_APPROVED, $checker, $comment);
                $this->record('approval.approved', $locked, $checker, ['maker_user_id' => $maker->getKey()], $comment);

                $executing = true;
                $proposed = $action->validate($subject, (array) $locked->payload['proposed']);
                if (Fingerprint::of(Fingerprint::normalize($proposed)) !== Fingerprint::of((array) $locked->payload['proposed'])) {
                    throw new AdminActionDenied('approvals.errors.stale');
                }
                $action->execute($subject, (array) $locked->payload['proposed'], ApprovalContext::approved($locked, $maker, $checker));

                $locked->forceFill(['status' => ApprovalRequest::STATUS_EXECUTED, 'executed_at' => now()])->save();
                $this->record('approval.executed', $locked, $checker, ['proposed' => $locked->payload['proposed']]);
            });
        } catch (Throwable $e) {
            // Everything was rolled back: nothing ran and the request is still open.
            if ($executing) {
                $this->record('approval.execution_failed', $request, $checker, ['error' => $e instanceof AdminActionDenied ? $e->messageKey : $e::class]);
            }

            throw $e;
        }

        if ($problem !== null) {
            throw new AdminActionDenied($problem);
        }
    }

    /**
     * Active account, the action's permission, and scope (Super Admin, or
     * Election Officer of that election).
     */
    private function mayAct(User $user, string $key, ?int $electionId): bool
    {
        return $user->hasPermission(ApprovalActions::permission($key))
            && ($user->isSuperAdmin() || ($electionId !== null && $this->assignments->isElectionOfficerFor($user, $electionId)));
    }

    private function lock(Model $subject): ?Model
    {
        return $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->first();
    }

    private function lockSubjectOf(ApprovalRequest $request): ?Model
    {
        $class = $this->actions->get($request->action_key)->subjectClass();

        return (new $class)->getMorphClass() === $request->subject_type
            ? (new $class)->newQuery()->whereKey($request->subject_id)->lockForUpdate()->first() : null;
    }

    /**
     * @return Builder<ApprovalRequest>
     */
    private function pendingFor(string $key, Model $subject): Builder
    {
        return ApprovalRequest::query()->where('status', ApprovalRequest::STATUS_PENDING)->where('action_key', $key)
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey());
    }

    private function closeOverdue(string $key, Model $subject): void
    {
        $this->pendingFor($key, $subject)->whereNotNull('expires_at')->where('expires_at', '<=', now())->lockForUpdate()->get()
            ->each(fn (ApprovalRequest $overdue) => $this->close($overdue, ApprovalRequest::STATUS_EXPIRED, null));
    }

    private function close(ApprovalRequest $request, string $status, ?User $by): void
    {
        $request->forceFill(['status' => $status])->save();
        $this->record('approval.'.$status, $request, $by, []);
    }

    private function mark(ApprovalRequest $request, string $status, User $checker, string $comment): void
    {
        $request->forceFill([
            'status' => $status,
            'decided_by_user_id' => $checker->getKey(),
            'decided_at' => now(),
            'decision_comment' => $comment,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(string $step, ApprovalRequest $request, ?User $actor, array $details, ?string $reason = null): void
    {
        $this->audit->record('approvals', $step, $request,
            new: ['action_key' => $request->action_key, 'subject_type' => $request->subject_type, 'subject_id' => $request->subject_id] + $details,
            reason: $reason, electionId: $request->election_id, actor: $actor);
    }

    private function text(string $value, string $errorKey): string
    {
        $value = trim($value);

        return $value === '' ? throw new AdminActionDenied($errorKey) : mb_substr($value, 0, 2000);
    }
}
