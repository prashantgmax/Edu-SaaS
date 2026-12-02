<?php

namespace App\Services\Auth;

use App\Models\LoginLog;
use App\Models\User;
use App\Support\LoginIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes login_logs (SRS §18): success, failure, lockout, logout, MFA events,
 * registrations and password resets — with IP and user agent. The attempted
 * identifier is stored only as an HMAC; passwords / OTPs are never recorded.
 */
final class LoginLogger
{
    public const SUCCESS = 'success';

    public const FAILURE = 'failure';

    public const LOCKOUT = 'lockout';

    public const LOGOUT = 'logout';

    public const MFA_CHALLENGE = 'mfa_challenge';

    public const MFA_SUCCESS = 'mfa_success';

    public const MFA_FAILURE = 'mfa_failure';

    public const REGISTERED = 'registered';

    public const PASSWORD_RESET = 'password_reset';

    public const PASSWORD_CHANGED = 'password_changed';

    public function record(string $guard, string $event, ?User $user, Request $request, ?LoginIdentifier $identifier = null, ?string $reason = null): void
    {
        (new LoginLog)->forceFill([
            'user_id' => $user?->getKey(),
            'identifier_hash' => $identifier?->hash(),
            'guard' => $guard,
            'event' => $event,
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ])->save();
    }
}
