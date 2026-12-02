<?php

namespace App\Services\Voting;

use App\Models\VotingSession;
use SensitiveParameter;

/**
 * Proof that the confirmation screen (SRS §11.1 step 4) was shown for exactly
 * these choices in exactly this voting session. Only choices with a valid
 * proof are cast, so the screen cannot be skipped and what was confirmed
 * cannot be replaced. Nothing is stored: the proof travels with the form.
 *
 * Its random part is the idempotency key of the submission: the same form
 * sent twice (double click, reload) is one vote with one reference.
 */
final class BallotConfirmation
{
    private const LENGTH = 64;

    public static function issue(VotingSession $session, #[SensitiveParameter] BallotPaper $paper): string
    {
        $key = bin2hex(random_bytes(self::LENGTH / 2));

        return $key.'.'.$paper->signature(self::context($key, $session));
    }

    /**
     * @return string the idempotency key of this submission
     *
     * @throws VotingDenied
     */
    public static function open(#[SensitiveParameter] string $confirmation, VotingSession $session, #[SensitiveParameter] BallotPaper $paper): string
    {
        [$key, $signature] = explode('.', $confirmation, 2) + ['', ''];
        if (preg_match('/^[0-9a-f]{'.self::LENGTH.'}$/D', $key) !== 1 || ! hash_equals($paper->signature(self::context($key, $session)), $signature)) {
            throw new VotingDenied('voting.errors.not_confirmed');
        }

        return $key;
    }

    private static function context(#[SensitiveParameter] string $key, VotingSession $session): string
    {
        return implode('|', [$key, $session->getKey(), $session->election_id]);
    }
}
