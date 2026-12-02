<?php

namespace App\Services\Otp\Channels;

use App\Enums\OtpPurpose;
use App\Notifications\WhatsApp\WhatsAppManager;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Services\Otp\OtpRecipient;
use App\Support\Mask;

/**
 * OTP via an approved WhatsApp authentication template (C-01).
 *
 * Used only when the recipient has a mobile number, has given WhatsApp
 * consent (SRS §13, C-15), and the configured driver delivers real messages
 * (the local "log" driver does not, so OTPs fall back to Email locally).
 */
final class WhatsAppOtpChannel implements OtpChannel
{
    public function __construct(private readonly WhatsAppManager $whatsapp) {}

    public function name(): string
    {
        return 'whatsapp';
    }

    public function canDeliver(OtpRecipient $recipient): bool
    {
        return $recipient->mobile !== null
            && $recipient->whatsappConsent
            && $this->whatsapp->driver()->deliversRealMessages();
    }

    public function maskedDestination(OtpRecipient $recipient): string
    {
        return Mask::phone($recipient->mobile);
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose, int $ttlMinutes): bool
    {
        $message = new WhatsAppMessage(
            to: (string) $recipient->mobile,
            template: (string) config('otp.whatsapp_template'),
            language: $recipient->locale,
            parameters: [$code, (string) $ttlMinutes],
        );

        return $this->whatsapp->driver()->send($message)->accepted;
    }

    public function verifiesMobile(): bool
    {
        return true;
    }
}
