<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API belongs to members (C-22): an active account that is not an
 * administrator, with a token that was made for members. Checked on every
 * request, not only when the token was made.
 */
class EnsureApiMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');
        abort_unless($user instanceof User && $user->isActive() && ! $user->isAdministrator() && $user->tokenCan('member'), 403);

        return $next($request);
    }
}
