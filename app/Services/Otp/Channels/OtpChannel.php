<?php

namespace App\Services\Otp\Channels;

use App\Enums\OtpPurpose;
use App\Services\Otp\OtpRecipient;

/**
 * Delivers an OTP over one channel. Implementations must never log the code.
 */
interface OtpChannel
{
    /** Channel name stored on the challenge: whatsapp | email | fake. */
    public function name(): string;

    /** Whether this channel can reach the recipient right now. */
    public function canDeliver(OtpRecipient $recipient): bool;

    /** Masked destination shown to the user ("+91******3210", "so*****@example.com"). */
    public function maskedDestination(OtpRecipient $recipient): string;

    /** True when the provider accepted the message. */
    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose, int $ttlMinutes): bool;

    /** Whether a successful delivery proves control of the MOBILE number (C-01). */
    public function verifiesMobile(): bool;
}
