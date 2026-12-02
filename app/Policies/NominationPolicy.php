<?php

namespace App\Policies;

use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\User;
use App\Services\Admin\AssignmentService;

/**
 * Nominations.
 *  - The nominating member may view their own nomination.
 *  - Administrators need the permission AND scope: Super Admin → all;
 *    Election Officer → nominations of ASSIGNED elections; Verification
 *    Officer → nominations ASSIGNED to them for document review (C-06).
 *  - Nobody reviews or decides their own nomination (C-22).
 */
class NominationPolicy
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function view(User $user, Nomination $nomination): bool
    {
        if (! $user->isAdministrator() && $this->isOwn($user, $nomination)) {
            return true;
        }

        return $user->hasPermission('nominations.view') && $this->inScope($user, $nomination);
    }

    /**
     * Open the review queue (its rows are scoped by AssignmentService).
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator() && $user->hasPermission('nominations.view');
    }

    /**
     * Supporting documents: administrators who review this nomination. Every
     * view is audited. Members see their own through the member area.
     */
    public function viewDocuments(User $user, Nomination $nomination): bool
    {
        return $this->review($user, $nomination);
    }

    /**
     * Hand a nomination to a Verification Officer. The roadmap's permission
     * list has no separate permission, so Super Admin only (BD-43, interim).
     */
    public function assignReviewer(User $user, Nomination $nomination): bool
    {
        return $user->isSuperAdmin() && $user->hasPermission('nominations.review');
    }

    public function review(User $user, Nomination $nomination): bool
    {
        return $user->hasPermission('nominations.review') && ! $this->isOwn($user, $nomination) && $this->inScope($user, $nomination);
    }

    public function approve(User $user, Nomination $nomination): bool
    {
        return $user->hasPermission('nominations.approve') && ! $this->isOwn($user, $nomination) && $this->inScope($user, $nomination);
    }

    public function reject(User $user, Nomination $nomination): bool
    {
        return $user->hasPermission('nominations.reject') && ! $this->isOwn($user, $nomination) && $this->inScope($user, $nomination);
    }

    private function isOwn(User $user, Nomination $nomination): bool
    {
        return Member::query()->whereKey($nomination->member_id)->value('user_id') === $user->getKey();
    }

    private function inScope(User $user, Nomination $nomination): bool
    {
        return $user->isSuperAdmin()
            || $this->assignments->isElectionOfficerFor($user, (int) $nomination->election_id)
            || $this->assignments->isAssignedTask($user, $nomination, AdminAssignment::TYPE_NOMINATION_REVIEW);
    }
}
