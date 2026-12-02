<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\OtpCodeRequest;
use App\Models\User;
use App\Services\Auth\AdminMfaService;
use App\Services\Auth\LoginLogger;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Admin MFA step. The admin guard session is created only here, after the
 * one-time code is verified. No "remember me" for administrators.
 */
class AdminMfaController extends Controller
{
    public function show(Request $request, OtpService $otp): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }

        $challenge = $otp->activeChallenge(OtpPurpose::AdminMfa, AdminMfaService::identifier($user));

        return view('admin.auth.mfa', ['destination' => $challenge?->destination_masked]);
    }

    public function verify(OtpCodeRequest $request, AdminMfaService $mfa, LoginLogger $logger): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }

        try {
            $mfa->verify($user, $request->validated('code'), $request);
        } catch (OtpException $e) {
            if ($e->reason === OtpException::TOO_MANY_ATTEMPTS) {
                return $this->restart($request, $e->userMessage());
            }

            return back()->withErrors(['code' => $e->userMessage()]);
        }

        $request->session()->forget(AdminLoginController::PENDING_KEY);
        Auth::guard('admin')->login($user, false);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $logger->record('admin', LoginLogger::SUCCESS, $user, $request);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function resend(Request $request, AdminMfaService $mfa): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }

        try {
            $challenge = $mfa->challenge($user, $request);
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->userMessage()]);
        }

        return back()->with('status', __('otp.sent', [
            'channel' => __('otp.channel.'.$challenge->channel),
            'destination' => $challenge->destinationMasked,
        ]));
    }

    /**
     * The administrator who passed the password step, if still valid.
     */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(AdminLoginController::PENDING_KEY);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find($pending['user_id'] ?? null);

        return $user !== null && $user->isActive() && $user->isAdministrator() ? $user : null;
    }

    private function restart(Request $request, ?string $message = null): RedirectResponse
    {
        $request->session()->forget(AdminLoginController::PENDING_KEY);

        return redirect()->route('admin.login')->withErrors(['identifier' => $message ?? __('auth.admin.mfa_expired')]);
    }
}
