<?php

namespace App\Http\Controllers\Public\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordResetService;
use App\Services\Otp\OtpException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Reset password with the OTP. Ends every other session and API token.
 */
class ResetPasswordController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('password_reset.identifier')) {
            return redirect()->route('password.request');
        }

        return view('public.auth.reset-password');
    }

    public function store(ResetPasswordRequest $request, PasswordResetService $reset): RedirectResponse
    {
        try {
            $user = $reset->reset(
                $request->validated('identifier'),
                $request->validated('code'),
                $request->validated('password'),
                $request,
            );
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->userMessage()]);
        }

        $request->session()->forget('password_reset.identifier');

        // Only reached after a valid OTP, so naming the right login page reveals
        // nothing to anyone but the account holder. Admins sign in at /admin.
        $loginRoute = $user->isAdministrator() ? 'admin.login' : 'login';

        return redirect()->route($loginRoute)->with('status', __('auth.passwords.reset_done'));
    }

    public function resend(ForgotPasswordRequest $request, PasswordResetService $reset): RedirectResponse
    {
        $reset->requestCode($request->validated('identifier'), $request->ip());

        return back()->with('status', __('auth.passwords.sent_generic'));
    }
}
