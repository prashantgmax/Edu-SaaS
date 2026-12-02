<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\LoginIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks an identifier (mobile or email, C-20) + password for one audience.
 *
 *  - member: accounts WITHOUT an admin role (separate accounts, C-22)
 *  - admin:  accounts WITH an admin role; the caller must still complete MFA
 *
 * Throttling: max N attempts per minute per identifier + IP, and a lockout
 * after M failures per identifier from any IP. Every outcome is logged.
 * The response never reveals whether the account exists.
 */
final class PasswordAuthenticator
{
    public const AUDIENCE_MEMBER = 'member';

    public const AUDIENCE_ADMIN = 'admin';

    private static ?string $timingHash = null;

    public function __construct(private readonly LoginLogger $logger) {}

    /**
     * @throws AuthenticationFailed|LoginThrottled
     */
    public function authenticate(string $identifierInput, string $password, string $audience, string $guard, Request $request): User
    {
        $identifier = LoginIdentifier::parse($identifierInput);
        $settings = (array) config('eams.login');

        $shortKey = "login:{$audience}:{$identifier->hash()}|{$request->ip()}";
        $lockKey = "login-lock:{$audience}:{$identifier->hash()}";

        foreach ([[$lockKey, (int) $settings['lockout_threshold']], [$shortKey, (int) $settings['max_attempts_per_minute']]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $this->logger->record($guard, LoginLogger::LOCKOUT, null, $request, $identifier);

                throw new LoginThrottled(RateLimiter::availableIn($key));
            }
        }

        $user = $identifier->findUser();

        // Always run a hash check so response time does not reveal unknown accounts.
        $passwordOk = Hash::check($password, $user?->password ?? self::timingHash());

        $reason = match (true) {
            $user === null => 'unknown_identifier',
            ! $passwordOk => 'wrong_password',
            ! $user->isActive() => 'inactive_account',
            $audience === self::AUDIENCE_ADMIN && ! $user->isAdministrator() => 'not_an_administrator',
            $audience === self::AUDIENCE_MEMBER && $user->isAdministrator() => 'administrator_at_member_login',
            default => null,
        };

        if ($reason !== null) {
            RateLimiter::hit($shortKey, 60);
            RateLimiter::hit($lockKey, (int) $settings['lockout_minutes'] * 60);
            $this->logger->record($guard, LoginLogger::FAILURE, $user, $request, $identifier, $reason);

            throw new AuthenticationFailed;
        }

        RateLimiter::clear($shortKey);
        RateLimiter::clear($lockKey);

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }

    private static function timingHash(): string
    {
        return self::$timingHash ??= Hash::make('timing-equalisation-only');
    }
}
