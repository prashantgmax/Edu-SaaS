<?php

namespace App\Services\Otp;

use App\Models\CommunicationConsent;
use App\Models\User;
use App\Support\PhoneNumber;

/**
 * Where an OTP may be delivered: mobile (WhatsApp, only with consent) and/or email.
 */
final class OtpRecipient
{
    public function __construct(
        public readonly ?string $mobile,
        public readonly ?string $email,
        public readonly bool $whatsappConsent,
        public readonly string $locale,
    ) {}

    public static function forUser(User $user): self
    {
        $latestConsent = CommunicationConsent::query()
            ->where('user_id', $user->getKey())
            ->where('channel', 'whatsapp')
            ->latest('consented_at')
            ->latest('id')
            ->value('status');

        return new self(
            mobile: PhoneNumber::normalize($user->mobile),
            email: $user->email,
            whatsappConsent: $latestConsent === CommunicationConsent::OPTED_IN,
            locale: $user->preferredLocale(),
        );
    }
}
