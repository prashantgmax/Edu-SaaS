<?php

namespace App\Services\Membership;

/**
 * Live result of a QR verification. $fields holds only organization-permitted
 * values (field key => display value).
 */
final class CardVerification
{
    public const VALID = 'valid';

    public const NOT_VALID = 'not_valid';

    public const VALIDITY_ENDED = 'validity_ended';

    /** The card itself was replaced or revoked: nothing about the member is shown. */
    public const CARD_WITHDRAWN = 'card_withdrawn';

    public const UNKNOWN = 'unknown';

    /**
     * @param  array<string, string>  $fields
     */
    public function __construct(public readonly string $result, public readonly array $fields = []) {}

    public function isValid(): bool
    {
        return $this->result === self::VALID;
    }
}
