<?php

namespace App\Services\Voting;

use RuntimeException;

/**
 * A vote or voting session that a rule does not allow. The key is translated
 * for the voter and never says anything about a choice.
 */
final class VotingDenied extends RuntimeException
{
    public function __construct(public readonly string $messageKey)
    {
        parent::__construct($messageKey);
    }

    public function userMessage(): string
    {
        return __($this->messageKey);
    }
}
