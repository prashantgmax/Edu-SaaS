<?php

namespace App\Services\Voting\Ballot;

use RuntimeException;
use SensitiveParameter;

/**
 * BALLOT SIDE. Keyed hash of one ballot: somebody who can change rows in the
 * database, but does not have the key, cannot change a ballot unnoticed.
 */
final class BallotIntegrity
{
    public static function hash(#[SensitiveParameter] string $id, int $electionId, int $contestId, #[SensitiveParameter] int $optionId): string
    {
        return hash_hmac('sha256', implode('|', ['ballot-v1', $id, $electionId, $contestId, $optionId]), self::key());
    }

    private static function key(): string
    {
        $key = (string) (config('voting.integrity_key') ?: config('app.key'));

        return $key === '' ? throw new RuntimeException('No key for ballot integrity is set.') : $key;
    }
}
