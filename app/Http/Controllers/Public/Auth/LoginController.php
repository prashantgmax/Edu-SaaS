<?php

namespace App\Http\Controllers\Public\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\AuthenticationFailed;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\LoginThrottled;
use App\Services\Auth\PasswordAuthenticator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Member login (mobile or email + password, C-20) and logout.
 * Administrator accounts cannot sign in here (C-22) — they use /admin/login.
 */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('public.auth.login');
    }

    public function store(LoginRequest $request, PasswordAuthenticator $authenticator, LoginLogger $logger): RedirectResponse
    {
        try {
            $user = $authenticator->authenticate(
                $request->validated('identifier'),
                $request->validated('password'),
                PasswordAuthenticator::AUDIENCE_MEMBER,
                'web',
                $request,
            );
        } catch (LoginThrottled|AuthenticationFailed $e) {
            return back()->withErrors(['identifier' => $e->userMessage()])->onlyInput('identifier');
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $logger->record('web', LoginLogger::SUCCESS, $user, $request);

        return redirect()->intended(route('member.dashboard'));
    }

    public function destroy(Request $request, LoginLogger $logger): RedirectResponse
    {
        $user = Auth::guard('web')->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user !== null) {
            $logger->record('web', LoginLogger::LOGOUT, $user, $request);
        }

        return redirect()->route('home')->with('status', __('auth.login.logged_out'));
    }
}
