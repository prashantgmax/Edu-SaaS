<?php

namespace App\Policies;

use App\Models\Election;
use App\Models\User;
use App\Services\Admin\AssignmentService;

/**
 * Election access = permission AND scope (SRS §3):
 * Super Admin → every election; Election Officer → ASSIGNED elections only.
 * Identical for web and any API route (policies are guard-independent).
 */
class ElectionPolicy
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('elections.view');
    }

    public function view(User $user, Election $election): bool
    {
        return $user->hasPermission('elections.view') && $this->inScope($user, $election);
    }

    public function update(User $user, Election $election): bool
    {
        return $user->hasPermission('elections.update') && $this->inScope($user, $election);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('elections.create');
    }

    public function publish(User $user, Election $election): bool
    {
        return $user->hasPermission('elections.publish') && $this->inScope($user, $election);
    }

    public function managePositions(User $user, Election $election): bool
    {
        return $user->hasPermission('positions.manage') && $this->inScope($user, $election);
    }

    public function manageRules(User $user, Election $election): bool
    {
        return $user->hasPermission('election_rules.manage') && $this->inScope($user, $election);
    }

    /**
     * Candidates and scrutiny overview of one election.
     */
    public function viewNominations(User $user, Election $election): bool
    {
        return $user->hasPermission('nominations.view') && $this->inScope($user, $election);
    }

    public function completeScrutiny(User $user, Election $election): bool
    {
        return $user->hasPermission('nominations.approve') && $this->inScope($user, $election);
    }

    public function publishCandidates(User $user, Election $election): bool
    {
        return $user->hasPermission('candidates.publish') && $this->inScope($user, $election);
    }

    /**
     * Voter lists (SRS §10): every step has its own permission.
     */
    public function viewVoters(User $user, Election $election): bool
    {
        foreach (['generate', 'approve', 'publish', 'freeze', 'amend', 'export'] as $permission) {
            if ($user->hasPermission('voters.'.$permission)) {
                return $this->inScope($user, $election);
            }
        }

        return false;
    }

    public function generateVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.generate') && $this->inScope($user, $election);
    }

    public function approveVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.approve') && $this->inScope($user, $election);
    }

    public function publishVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.publish') && $this->inScope($user, $election);
    }

    public function freezeVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.freeze') && $this->inScope($user, $election);
    }

    public function amendVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.amend') && $this->inScope($user, $election);
    }

    public function exportVoters(User $user, Election $election): bool
    {
        return $user->hasPermission('voters.export') && $this->inScope($user, $election);
    }

    /**
     * Results (SRS §12): every step has its own permission.
     */
    public function viewResults(User $user, Election $election): bool
    {
        foreach (['results.count', 'results.verify', 'results.approve', 'results.publish', 'results.resolve_tie', 'voting.monitor'] as $permission) {
            if ($user->hasPermission($permission)) {
                return $this->inScope($user, $election);
            }
        }

        return false;
    }

    public function countResults(User $user, Election $election): bool
    {
        return $user->hasPermission('results.count') && $this->inScope($user, $election);
    }

    public function verifyResults(User $user, Election $election): bool
    {
        return $user->hasPermission('results.verify') && $this->inScope($user, $election);
    }

    public function resolveTies(User $user, Election $election): bool
    {
        return $user->hasPermission('results.resolve_tie') && $this->inScope($user, $election);
    }

    public function approveResults(User $user, Election $election): bool
    {
        return $user->hasPermission('results.approve') && $this->inScope($user, $election);
    }

    public function publishResults(User $user, Election $election): bool
    {
        return $user->hasPermission('results.publish') && $this->inScope($user, $election);
    }

    public function assignOfficers(User $user, Election $election): bool
    {
        return $user->hasPermission('elections.assign_officers') && $this->inScope($user, $election);
    }

    private function inScope(User $user, Election $election): bool
    {
        return $user->isSuperAdmin() || $this->assignments->isElectionOfficerFor($user, (int) $election->getKey());
    }
}
