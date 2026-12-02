<?php

namespace App\Services\Otp\Channels;

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Services\Otp\OtpRecipient;
use App\Support\Mask;
use Illuminate\Contracts\Mail\Mailer;
use Throwable;

/**
 * OTP by email — fallback channel (C-01). Sent synchronously so the code is
 * never written into a queue payload.
 */
final class EmailOtpChannel implements OtpChannel
{
    public function __construct(private readonly Mailer $mailer) {}

    public function name(): string
    {
        return 'email';
    }

    public function canDeliver(OtpRecipient $recipient): bool
    {
        return $recipient->email !== null && $recipient->email !== '';
    }

    public function maskedDestination(OtpRecipient $recipient): string
    {
        return Mask::email($recipient->email);
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose, int $ttlMinutes): bool
    {
        try {
            $this->mailer->to((string) $recipient->email)
                ->send((new OtpMail($code, $purpose, $ttlMinutes))->locale($recipient->locale));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    public function verifiesMobile(): bool
    {
        return false;
    }
}
