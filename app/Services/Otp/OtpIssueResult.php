<?php

namespace App\Services\Otp;

use App\Models\OtpVerification;

/**
 * What the user may be told after an OTP was sent. Never contains the code.
 */
final class OtpIssueResult
{
    public function __construct(
        public readonly OtpVerification $challenge,
        public readonly string $channel,
        public readonly string $destinationMasked,
        public readonly int $expiresInSeconds,
        public readonly int $resendAvailableInSeconds,
    ) {}

    /**
     * @return array{channel: string, destination: string, expires_in: int, resend_in: int}
     */
    public function toArray(): array
    {
        return [
            'channel' => $this->channel,
            'destination' => $this->destinationMasked,
            'expires_in' => $this->expiresInSeconds,
            'resend_in' => $this->resendAvailableInSeconds,
        ];
    }
}
