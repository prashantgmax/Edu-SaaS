<?php

namespace App\Policies;

use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\User;
use App\Services\Admin\AssignmentService;

/**
 * Membership records.
 *  - A member may view their own record (ownership, not a permission).
 *  - Administrators need the permission AND scope: Super Admin → all;
 *    Verification Officer → applications ASSIGNED to them (SRS §3).
 */
class MemberPolicy
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function view(User $user, Member $member): bool
    {
        if ($user->getKey() === $member->user_id && ! $user->isAdministrator()) {
            return true;
        }

        return $user->hasPermission('members.view') && $this->inScope($user, $member);
    }

    /**
     * Profile photo and identity proof (roadmap Phase 6): the applicant, and
     * administrators who verify this application — Super Admin, or the
     * Verification Officer it is assigned to. Election Officers never.
     */
    public function viewDocuments(User $user, Member $member): bool
    {
        if (! $user->isAdministrator()) {
            return $user->getKey() === $member->user_id;
        }

        // A Draft is private to the applicant until it is submitted.
        return ! $member->isDraft() && $user->hasPermission('members.verify') && $this->inScope($user, $member);
    }

    /**
     * Open the verification queue (its content is scoped separately).
     */
    public function viewQueue(User $user): bool
    {
        return $user->hasPermission('members.verify')
            || $user->hasPermission('members.approve')
            || $user->hasPermission('members.reject');
    }

    /**
     * Hand applications to Verification Officers. The roadmap's permission
     * list has no separate permission for this, so it is Super Admin only
     * (BD-43, interim).
     */
    public function assignVerifier(User $user, Member $member): bool
    {
        return $user->isSuperAdmin() && $user->hasPermission('members.verify');
    }

    public function verify(User $user, Member $member): bool
    {
        return $user->hasPermission('members.verify') && $this->inScope($user, $member);
    }

    public function approve(User $user, Member $member): bool
    {
        return $user->hasPermission('members.approve') && $this->inScope($user, $member);
    }

    public function reject(User $user, Member $member): bool
    {
        return $user->hasPermission('members.reject') && $this->inScope($user, $member);
    }

    /**
     * Open the member list (its rows are scoped by MemberDirectory).
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator() && $user->hasPermission('members.view');
    }

    public function suspend(User $user, Member $member): bool
    {
        return $user->hasPermission('members.suspend') && $this->inScope($user, $member);
    }

    public function reactivate(User $user, Member $member): bool
    {
        return $user->hasPermission('members.reactivate') && $this->inScope($user, $member);
    }

    /**
     * Profile correction. Nobody corrects their own member record here.
     */
    public function edit(User $user, Member $member): bool
    {
        return $user->hasPermission('members.edit') && $user->getKey() !== $member->user_id && $this->inScope($user, $member);
    }

    private function inScope(User $user, Member $member): bool
    {
        return $user->isSuperAdmin()
            || $this->assignments->isAssignedTask($user, $member, AdminAssignment::TYPE_MEMBER_VERIFICATION);
    }
}
