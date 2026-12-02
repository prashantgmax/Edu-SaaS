<?php

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpIssueResult;
use App\Services\Otp\OtpRecipient;
use App\Services\Otp\OtpService;

/**
 * Reusable step-up OTP for sensitive actions — first used by online voting
 * (SRS §11.1 step 1, Phase 18). The code is bound to a scope (e.g.
 * "election") and scope id, so a code issued for one election can never
 * verify another. SRS §11.2: OTP alone is NOT complete election security —
 * voting adds eligibility, window and ballot-secrecy controls.
 */
final class StepUpVerificationService
{
    public function __construct(private readonly OtpService $otp) {}

    /**
     * @throws OtpException
     */
    public function start(User $user, string $scope, int|string $scopeId, ?string $ip): OtpIssueResult
    {
        return $this->otp->issue(
            OtpPurpose::VotingStepUp,
            self::identifier($user),
            OtpRecipient::forUser($user),
            $user->getKey(),
            ['scope' => $scope, 'scope_id' => (string) $scopeId],
            $ip,
        );
    }

    /**
     * @throws OtpException
     */
    public function verify(User $user, string $code, string $scope, int|string $scopeId): OtpVerification
    {
        return $this->otp->verify(
            OtpPurpose::VotingStepUp,
            self::identifier($user),
            $code,
            ['scope' => $scope, 'scope_id' => (string) $scopeId],
        );
    }

    public static function identifier(User $user): string
    {
        return 'user:'.$user->getKey();
    }
}
