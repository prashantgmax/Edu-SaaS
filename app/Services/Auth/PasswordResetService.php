<?php

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpRecipient;
use App\Services\Otp\OtpService;
use App\Support\LoginIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Forgot / reset password with an OTP (WhatsApp or Email, C-01).
 *
 * requestCode() behaves identically whether or not the account exists, and
 * swallows cooldown / limit errors, so the response never reveals an account.
 * reset() changes the password and ends every other session and API token.
 */
final class PasswordResetService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly SessionInvalidator $sessions,
        private readonly LoginLogger $logger,
    ) {}

    public function requestCode(string $identifierInput, ?string $ip): void
    {
        $user = LoginIdentifier::parse($identifierInput)->findUser();

        if ($user === null || ! $user->isActive()) {
            return;
        }

        try {
            $this->otp->issue(OtpPurpose::PasswordReset, self::identifier($user), OtpRecipient::forUser($user), $user->getKey(), [], $ip);
        } catch (OtpException $e) {
            // Not surfaced (would reveal that the account exists). Reason only, no identifiers.
            Log::channel('security')->info('Password reset OTP not sent.', ['reason' => $e->reason]);
        }
    }

    /**
     * @throws OtpException
     */
    public function reset(string $identifierInput, string $code, string $newPassword, Request $request): User
    {
        $identifier = LoginIdentifier::parse($identifierInput);
        $user = $identifier->findUser();

        if ($user === null || ! $user->isActive()) {
            throw OtpException::invalid();
        }

        $this->otp->verify(OtpPurpose::PasswordReset, self::identifier($user), $code);

        DB::transaction(function () use ($user, $newPassword): void {
            $user->forceFill(['password' => $newPassword, 'password_changed_at' => now()])->save();
            $this->sessions->invalidate($user);
        });

        $this->logger->record('password_reset', LoginLogger::PASSWORD_RESET, $user, $request, $identifier);

        return $user;
    }

    public static function identifier(User $user): string
    {
        return 'user:'.$user->getKey();
    }
}
