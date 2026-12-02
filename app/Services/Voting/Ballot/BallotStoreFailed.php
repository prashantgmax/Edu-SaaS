<?php

namespace App\Services\Voting\Ballot;

use Illuminate\Database\ConcurrencyErrorDetector;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * BALLOT SIDE. A ballot could not be stored. Deliberately carries nothing of
 * the original error — no SQL, no values, no previous exception — because it
 * may be reported to a log or an error tracker.
 */
final class BallotStoreFailed extends RuntimeException
{
    private function __construct(public readonly bool $retryable)
    {
        parent::__construct('A ballot could not be stored.');
    }

    public static function from(#[SensitiveParameter] Throwable $cause): self
    {
        return new self((new ConcurrencyErrorDetector)->causedByConcurrencyError($cause));
    }
}
