<?php

namespace App\Services\Voting\Voter;

use App\Support\Hmac;
use App\Support\RandomCode;
use SensitiveParameter;

/**
 * VOTER SIDE. Vote confirmation reference (SRS §11.1 step 5, C-14): proves
 * that a member voted in a contest, never what. Made from the random key of
 * the submission with the application key, so the same submission sent again
 * gets the same reference and nobody can work it out. Only its hash is
 * stored, on the participation.
 */
final class ConfirmationReference
{
    private const PREFIX = 'VOTE';

    public static function of(#[SensitiveParameter] string $submissionKey, int $memberId, int $contestId): string
    {
        $length = min(32, max(12, (int) config('voting.reference_length', 16)));
        $bytes = (string) hex2bin(Hmac::hash('vote-reference', implode('|', [$submissionKey, $memberId, $contestId])));

        return self::PREFIX.'-'.implode('-', str_split(RandomCode::fromBytes(substr($bytes, 0, $length)), 4));
    }

    public static function hash(#[SensitiveParameter] string $reference): string
    {
        return Hmac::hash('vote-confirmation', (string) preg_replace('/[^0-9A-Z]/', '', strtoupper($reference)));
    }
}
