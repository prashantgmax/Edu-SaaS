<?php

namespace App\Services\Otp\Channels;

use App\Enums\OtpPurpose;
use App\Services\Otp\OtpRecipient;
use App\Support\Mask;
use LogicException;

/**
 * Automated-test channel: keeps sent codes in memory so tests can read them.
 * Refused outside the local/testing environments (and by ProductionGuard).
 * It is NOT a bypass: codes still go through normal verification.
 */
final class FakeOtpChannel implements OtpChannel
{
    /** @var list<array{purpose: OtpPurpose, mobile: ?string, email: ?string, code: string}> */
    private static array $sent = [];

    private static bool $verifiesMobile = true;

    public function __construct()
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('The fake OTP channel is only available in local/testing environments.');
        }
    }

    public function name(): string
    {
        return 'fake';
    }

    public function canDeliver(OtpRecipient $recipient): bool
    {
        return $recipient->mobile !== null || $recipient->email !== null;
    }

    public function maskedDestination(OtpRecipient $recipient): string
    {
        return $recipient->mobile !== null ? Mask::phone($recipient->mobile) : Mask::email($recipient->email);
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose, int $ttlMinutes): bool
    {
        self::$sent[] = ['purpose' => $purpose, 'mobile' => $recipient->mobile, 'email' => $recipient->email, 'code' => $code];

        return true;
    }

    public function verifiesMobile(): bool
    {
        return self::$verifiesMobile;
    }

    // ----- test helpers -------------------------------------------------------

    public static function reset(): void
    {
        self::$sent = [];
        self::$verifiesMobile = true;
    }

    /** Simulate an email-type channel (delivery does not prove the mobile). */
    public static function deliverAsEmail(): void
    {
        self::$verifiesMobile = false;
    }

    /**
     * @return list<array{purpose: OtpPurpose, mobile: ?string, email: ?string, code: string}>
     */
    public static function sent(): array
    {
        return self::$sent;
    }

    public static function lastCode(?OtpPurpose $purpose = null): ?string
    {
        for ($i = count(self::$sent) - 1; $i >= 0; $i--) {
            if ($purpose === null || self::$sent[$i]['purpose'] === $purpose) {
                return self::$sent[$i]['code'];
            }
        }

        return null;
    }
}
