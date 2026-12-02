<?php

namespace App\Services\Voting;

/**
 * Filling of random length for pages and forms that carry a choice: somebody
 * who watches the encrypted connection sees the size of what is sent, and the
 * size must not give away which (longer or shorter) name was chosen.
 */
final class Padding
{
    public static function random(): string
    {
        return bin2hex(random_bytes(random_int(16, 512)));
    }
}
