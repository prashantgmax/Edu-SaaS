<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\RegistrationOtpRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\SendOtpRequest;
use App\Http\Resources\AuthenticatedUserResource;
use App\Models\User;
use App\Services\Auth\AccountRegistrationService;
use App\Services\Auth\AuthenticationFailed;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\LoginThrottled;
use App\Services\Auth\PasswordAuthenticator;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\RegistrationUnavailable;
use App\Services\Otp\OtpException;
use App\Services\Voting\Voter\VotingSessionService;
use App\Support\ApiResponse;
use App\Support\Mask;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/auth — member authentication for the future Android app (SRS §24).
 * Same services, rules and messages as the web flows. OTP codes are never
 * returned; administrator accounts cannot obtain API tokens.
 */
class AuthController extends Controller
{
    public function register(RegisterRequest $request, AccountRegistrationService $registration): JsonResponse
    {
        try {
            $result = $registration->start($request->validated(), app()->getLocale(), $request->ip());
        } catch (OtpException $e) {
            return $this->otpError($e, 'mobile');
        }

        return ApiResponse::success([
            'mobile' => Mask::phone($request->validated('mobile')),
            'otp' => $result->toArray(),
        ], __('api.auth.otp_sent'), 202);
    }

    public function sendOtp(SendOtpRequest $request, AccountRegistrationService $registration, PasswordResetService $reset): JsonResponse
    {
        if ($request->validated('purpose') === 'password_reset') {
            $reset->requestCode($request->validated('identifier'), $request->ip());

            return ApiResponse::success(null, __('auth.passwords.sent_generic'), 202);
        }

        $mobile = PhoneNumber::normalize($request->validated('identifier'));
        if ($mobile === null) {
            return ApiResponse::error(__('api.validation_failed'), 422, ['identifier' => [__('auth.register.mobile_invalid')]]);
        }

        try {
            $result = $registration->resend($mobile, $request->ip());
        } catch (OtpException $e) {
            return $this->otpError($e, 'identifier');
        }

        return ApiResponse::success(['otp' => $result->toArray()], __('api.auth.otp_sent'), 202);
    }

    public function verifyOtp(RegistrationOtpRequest $request, AccountRegistrationService $registration, LoginLogger $logger): JsonResponse
    {
        try {
            $user = $registration->complete($request->validated('mobile'), $request->validated('code'), $request);
        } catch (OtpException $e) {
            return $this->otpError($e, 'code');
        } catch (RegistrationUnavailable $e) {
            return ApiResponse::error(__('api.validation_failed'), 422, ['mobile' => [$e->userMessage()]]);
        }

        $logger->record('api', LoginLogger::SUCCESS, $user, $request);

        return $this->tokenResponse($user, $request->validated('device_name'), __('api.auth.account_created'), 201);
    }

    public function login(LoginRequest $request, PasswordAuthenticator $authenticator, LoginLogger $logger): JsonResponse
    {
        try {
            $user = $authenticator->authenticate(
                $request->validated('identifier'),
                $request->validated('password'),
                PasswordAuthenticator::AUDIENCE_MEMBER,
                'api',
                $request,
            );
        } catch (LoginThrottled $e) {
            return ApiResponse::error($e->userMessage(), 429, [], ['Retry-After' => (string) $e->retryAfterSeconds]);
        } catch (AuthenticationFailed $e) {
            return ApiResponse::error(__('api.validation_failed'), 422, ['identifier' => [$e->userMessage()]]);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $logger->record('api', LoginLogger::SUCCESS, $user, $request);

        return $this->tokenResponse($user, $request->validated('device_name'), __('api.auth.logged_in'));
    }

    public function logout(Request $request, LoginLogger $logger, VotingSessionService $voting): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $voting->endAllOf($user);
        $user->currentAccessToken()->delete();
        $logger->record('api', LoginLogger::LOGOUT, $user, $request);

        return ApiResponse::success(null, __('auth.login.logged_out'));
    }

    public function forgotPassword(ForgotPasswordRequest $request, PasswordResetService $reset): JsonResponse
    {
        $reset->requestCode($request->validated('identifier'), $request->ip());

        return ApiResponse::success(null, __('auth.passwords.sent_generic'), 202);
    }

    public function resetPassword(ResetPasswordRequest $request, PasswordResetService $reset): JsonResponse
    {
        try {
            $reset->reset($request->validated('identifier'), $request->validated('code'), $request->validated('password'), $request);
        } catch (OtpException $e) {
            return $this->otpError($e, 'code');
        }

        return ApiResponse::success(null, __('auth.passwords.reset_done'));
    }

    private function tokenResponse(User $user, string $deviceName, string $message, int $status = 200): JsonResponse
    {
        $token = $user->createToken($deviceName, ['member']);

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String()
                ?? now()->addMinutes((int) config('sanctum.expiration'))->toIso8601String(),
            'user' => new AuthenticatedUserResource($user),
        ], $message, $status);
    }

    private function otpError(OtpException $e, string $field): JsonResponse
    {
        $limited = in_array($e->reason, [OtpException::COOLDOWN, OtpException::DAILY_LIMIT], true);

        return ApiResponse::error(
            $limited ? $e->userMessage() : __('api.validation_failed'),
            $limited ? 429 : 422,
            [$field => [$e->userMessage()]],
            $e->reason === OtpException::COOLDOWN ? ['Retry-After' => (string) $e->retryAfterSeconds] : [],
        );
    }
}
