<?php

namespace App\Services\Membership;

use RuntimeException;

/**
 * A membership application action was refused (not editable, incomplete,
 * payment outstanding, ...). Carries a translation key shown to the member.
 */
final class ApplicationDenied extends RuntimeException
{
    /**
     * @param  list<string>  $details  translation keys of individual problems
     */
    public function __construct(public readonly string $messageKey, public readonly array $details = [])
    {
        parent::__construct($messageKey);
    }

    public function userMessage(): string
    {
        return __($this->messageKey);
    }
}
