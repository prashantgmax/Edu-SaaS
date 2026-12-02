<?php

namespace App\Policies;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\Approvals\ApprovalActions;
use App\Services\Approvals\ApprovalService;

/**
 * Maker-checker requests. Who may see and decide is decided in ApprovalService
 * (permission + scope + not the maker); nothing is repeated here.
 */
class ApprovalRequestPolicy
{
    public function __construct(private readonly ApprovalService $approvals) {}

    /**
     * Checkers, and administrators who can make requests.
     */
    public function viewAny(User $user): bool
    {
        if ($user->hasPermission('approvals.check')) {
            return true;
        }

        foreach (ApprovalActions::keys() as $key) {
            if ($user->hasPermission(ApprovalActions::permission($key))) {
                return true;
            }
        }

        return false;
    }

    public function view(User $user, ApprovalRequest $request): bool
    {
        return $this->viewAny($user) && $this->approvals->visibleTo($user)->whereKey($request->getKey())->exists();
    }

    public function decide(User $user, ApprovalRequest $request): bool
    {
        return $this->approvals->mayDecide($user, $request);
    }
}
