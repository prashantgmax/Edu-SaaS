<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\AdminMfaService;
use App\Services\Auth\AuthenticationFailed;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\LoginThrottled;
use App\Services\Auth\PasswordAuthenticator;
use App\Services\Otp\OtpException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Separate admin login (/admin/login). A correct password does NOT sign the
 * administrator in: it only starts the mandatory MFA step (SRS §20).
 */
class AdminLoginController extends Controller
{
    public const PENDING_KEY = 'admin_mfa';

    public const PENDING_MINUTES = 10;

    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function store(LoginRequest $request, PasswordAuthenticator $authenticator, AdminMfaService $mfa): RedirectResponse
    {
        try {
            $user = $authenticator->authenticate(
                $request->validated('identifier'),
                $request->validated('password'),
                PasswordAuthenticator::AUDIENCE_ADMIN,
                'admin',
                $request,
            );
            $challenge = $mfa->challenge($user, $request);
        } catch (LoginThrottled|AuthenticationFailed|OtpException $e) {
            return back()->withErrors(['identifier' => $e->userMessage()])->onlyInput('identifier');
        }

        $request->session()->regenerate();
        $request->session()->put(self::PENDING_KEY, [
            'user_id' => $user->getKey(),
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('admin.mfa')->with('status', __('otp.sent', [
            'channel' => __('otp.channel.'.$challenge->channel),
            'destination' => $challenge->destinationMasked,
        ]));
    }

    public function destroy(Request $request, LoginLogger $logger): RedirectResponse
    {
        $user = Auth::guard('admin')->user();

        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user !== null) {
            $logger->record('admin', LoginLogger::LOGOUT, $user, $request);
        }

        return redirect()->route('admin.login')->with('status', __('auth.login.logged_out'));
    }
}
