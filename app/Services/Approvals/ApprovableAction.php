<?php

namespace App\Services\Approvals;

use App\Services\Admin\AdminActionDenied;
use Illuminate\Database\Eloquent\Model;

/**
 * An important election action that may need a second person (SRS §14).
 * Election phases implement this and register it with ApprovalActions; they
 * start the action only through ApprovalService::submit().
 */
interface ApprovableAction
{
    /**
     * Key from config/approvals.php.
     */
    public function key(): string;

    /**
     * @return class-string<Model>
     */
    public function subjectClass(): string;

    /**
     * The election this belongs to: decides which officers may act.
     */
    public function electionId(Model $subject): ?int;

    /**
     * Short name of the subject for lists.
     */
    public function label(Model $subject): string;

    /**
     * Everything the decision depends on. If any of it changes after the
     * request was made, the request is stale and can no longer be approved.
     *
     * @return array<string, mixed>
     */
    public function state(Model $subject): array;

    /**
     * Check and normalize the proposed change. Called with the subject locked,
     * when the request is made and again right before it is executed.
     *
     * @param  array<string, mixed>  $proposed
     * @return array<string, mixed>
     *
     * @throws AdminActionDenied
     */
    public function validate(Model $subject, array $proposed): array;

    /**
     * What the checker sees. Never ballot choices or secrets.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $proposed
     * @return list<array{label: string, old: ?string, new: ?string}>
     */
    public function changes(array $before, array $proposed): array;

    /**
     * Do it. Runs inside the deciding transaction with the subject locked;
     * called by ApprovalService only.
     *
     * @param  array<string, mixed>  $proposed
     *
     * @throws AdminActionDenied
     */
    public function execute(Model $subject, array $proposed, ApprovalContext $context): void;
}
