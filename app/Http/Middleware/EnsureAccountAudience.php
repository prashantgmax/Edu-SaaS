<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps member and admin areas apart (C-22) and enforces account state on
 * every request, not just at login:
 *
 *   account:member — signed in on the web guard, active, NOT an administrator
 *   account:admin  — signed in on the admin guard, active, holds an admin role
 *
 * A session that no longer qualifies (deactivated, role removed) is ended.
 */
class EnsureAccountAudience
{
    public function handle(Request $request, Closure $next, string $audience): Response
    {
        $guard = $audience === 'admin' ? 'admin' : 'web';
        /** @var User|null $user */
        $user = Auth::guard($guard)->user();

        $allowed = $user !== null
            && $user->isActive()
            && ($audience === 'admin' ? $user->isAdministrator() : ! $user->isAdministrator());

        if ($allowed) {
            return $next($request);
        }

        Auth::guard($guard)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(403);
        }

        return redirect()->route($audience === 'admin' ? 'admin.login' : 'login')
            ->withErrors(['identifier' => __('auth.account_unavailable')]);
    }
}
