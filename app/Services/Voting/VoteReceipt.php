<?php

namespace App\Services\Voting;

/**
 * What a voter gets after casting: one confirmation reference per contest
 * (C-14) — and nothing that says what was chosen.
 */
final class VoteReceipt
{
    /**
     * @param  array<int, string>  $references  contest id => confirmation reference
     * @param  bool  $repeated  the same submission arrived again (double click); nothing was stored this time
     */
    public function __construct(public readonly array $references, public readonly bool $repeated = false) {}
}
