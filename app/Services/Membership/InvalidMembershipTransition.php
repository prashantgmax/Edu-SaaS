<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use LogicException;

/**
 * A status change that the configured transition map does not allow.
 */
final class InvalidMembershipTransition extends LogicException
{
    public function __construct(public readonly MembershipStatus $from, public readonly MembershipStatus $to)
    {
        parent::__construct("Membership status cannot change from {$from->value} to {$to->value}.");
    }
}
