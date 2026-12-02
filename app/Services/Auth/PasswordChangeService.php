<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Password change by a signed-in member (SRS §6 "Password Management").
 *
 * The current password is required, so an unattended or stolen session cannot
 * take the account over; wrong attempts are limited per account. Every other
 * session, remember-me cookie and API token ends; this session continues
 * under a new id.
 */
final class PasswordChangeService
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly SessionInvalidator $sessions, private readonly LoginLogger $logger) {}

    /**
     * @throws AuthenticationFailed the current password is wrong
     * @throws LoginThrottled
     */
    public function change(User $user, string $currentPassword, string $newPassword, Request $request): void
    {
        $key = 'password-change:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new LoginThrottled(RateLimiter::availableIn($key));
        }

        if (! Hash::check($currentPassword, (string) $user->password)) {
            RateLimiter::hit($key, (int) config('eams.login.lockout_minutes', 15) * 60);
            $this->logger->record('web', LoginLogger::FAILURE, $user, $request, reason: 'wrong_current_password');

            throw new AuthenticationFailed;
        }

        RateLimiter::clear($key);
        $request->session()->regenerate(destroy: true);

        DB::transaction(function () use ($user, $newPassword, $request): void {
            $user->forceFill(['password' => $newPassword, 'password_changed_at' => now()])->save();
            $this->sessions->invalidate($user, $request->session()->getId());
        });

        $this->logger->record('web', LoginLogger::PASSWORD_CHANGED, $user, $request);
    }
}
