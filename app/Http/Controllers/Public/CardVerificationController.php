<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Membership\CardService;
use App\Services\Membership\CardVerification;
use Illuminate\Http\Response;

/**
 * Public QR verification (SRS §5.1, §15). Token only: there is no lookup by
 * membership number (business decision), so members cannot be enumerated.
 * Unknown tokens of any shape give the same 404 page.
 */
class CardVerificationController extends Controller
{
    public function __invoke(string $token, CardService $cards): Response
    {
        $verification = $cards->verify($token);

        return response()
            ->view('public.card-verify', ['verification' => $verification], $verification->result === CardVerification::UNKNOWN ? 404 : 200)
            ->withHeaders([
                'X-Robots-Tag' => 'noindex, nofollow, noarchive',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }
}
