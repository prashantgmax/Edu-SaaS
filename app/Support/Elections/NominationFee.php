<?php

namespace App\Support\Elections;

use App\Models\Election;
use App\Models\ElectionPosition;
use App\Support\Money;

/**
 * Nomination fee per election or post (SRS §9.3): the post's fee if one is
 * set, otherwise the election's. Not set at all = not decided, which is not
 * the same as 0.00 (no fee).
 */
final class NominationFee
{
    public static function for(Election $election, ElectionPosition $contest): ?string
    {
        $fee = $contest->nomination_fee ?? $election->nomination_fee;

        return $fee === null ? null : Money::normalize((string) $fee);
    }
}
