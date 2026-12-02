<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends every other way a user is signed in after a password change:
 * database sessions (web guard), remember-me cookies (token rotated) and all
 * Sanctum API tokens. Admin-guard sessions are additionally invalidated by the
 * auth.session middleware, which detects the changed password hash.
 */
final class SessionInvalidator
{
    public function invalidate(User $user, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        }

        $user->tokens()->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
