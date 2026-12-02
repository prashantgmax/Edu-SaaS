<?php

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpIssueResult;
use App\Services\Otp\OtpRecipient;
use App\Services\Otp\OtpService;
use Illuminate\Http\Request;

/**
 * Mandatory admin multi-factor authentication (SRS §20).
 *
 * Interim method (BD-33 pending): a one-time code over the OTP channels
 * (WhatsApp with consent, else Email) on EVERY admin login. SMS is excluded.
 * A TOTP authenticator can be added behind this service if chosen.
 */
final class AdminMfaService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly LoginLogger $logger,
    ) {}

    /**
     * @throws OtpException
     */
    public function challenge(User $user, Request $request): OtpIssueResult
    {
        $result = $this->otp->issue(OtpPurpose::AdminMfa, self::identifier($user), OtpRecipient::forUser($user), $user->getKey(), [], $request->ip());

        $this->logger->record('admin', LoginLogger::MFA_CHALLENGE, $user, $request);

        return $result;
    }

    /**
     * @throws OtpException
     */
    public function verify(User $user, string $code, Request $request): void
    {
        try {
            $this->otp->verify(OtpPurpose::AdminMfa, self::identifier($user), $code);
        } catch (OtpException $e) {
            $this->logger->record('admin', LoginLogger::MFA_FAILURE, $user, $request, reason: $e->reason);

            throw $e;
        }

        $this->logger->record('admin', LoginLogger::MFA_SUCCESS, $user, $request);
    }

    public static function identifier(User $user): string
    {
        return 'user:'.$user->getKey();
    }
}
