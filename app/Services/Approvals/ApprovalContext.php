<?php

namespace App\Services\Approvals;

use App\Models\ApprovalRequest;
use App\Models\User;
use LogicException;

/**
 * Proof handed to ApprovableAction::execute(): who asked and who approved.
 * It cannot be built for an action that needs a second person without an
 * approved request decided by somebody else.
 */
final class ApprovalContext
{
    private function __construct(
        public readonly User $maker,
        public readonly ?User $checker,
        public readonly ?ApprovalRequest $request,
        public readonly string $reason,
        public readonly string $actionKey,
    ) {}

    public static function approved(ApprovalRequest $request, User $maker, User $checker): self
    {
        $proven = $request->exists
            && $request->status === ApprovalRequest::STATUS_APPROVED
            && $request->requested_by_user_id === $maker->getKey()
            && $request->decided_by_user_id === $checker->getKey()
            && $maker->getKey() !== $checker->getKey();

        if (! $proven) {
            throw new LogicException('An action that needs a second person has no valid approval.');
        }

        return new self($maker, $checker, $request, (string) $request->reason, $request->action_key);
    }

    public static function withoutSecondPerson(string $actionKey, User $maker, string $reason): self
    {
        if (ApprovalActions::requiresSecondPerson($actionKey)) {
            throw new LogicException("Action [{$actionKey}] needs a second person.");
        }

        return new self($maker, null, null, $reason, $actionKey);
    }
}
