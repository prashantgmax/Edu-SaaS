<?php

namespace App\Http\Controllers\Public\Auth;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegistrationOtpRequest;
use App\Services\Auth\AccountRegistrationService;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\RegistrationUnavailable;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Account creation, step 2 of 2: verify the OTP → account created → signed in.
 */
class RegistrationOtpController extends Controller
{
    public function show(Request $request, OtpService $otp): View|RedirectResponse
    {
        $mobile = $request->session()->get('registration.mobile');
        $challenge = is_string($mobile)
            ? $otp->activeChallenge(OtpPurpose::Registration, AccountRegistrationService::identifier($mobile))
            : null;

        if ($challenge === null) {
            $request->session()->forget('registration.mobile');

            return redirect()->route('register')->withErrors(['mobile' => __('auth.register.session_expired')]);
        }

        return view('public.auth.register-verify', ['destination' => $challenge->destination_masked]);
    }

    public function verify(RegistrationOtpRequest $request, AccountRegistrationService $registration, LoginLogger $logger): RedirectResponse
    {
        try {
            $user = $registration->complete($request->validated('mobile'), $request->validated('code'), $request);
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->userMessage()]);
        } catch (RegistrationUnavailable $e) {
            $request->session()->forget('registration.mobile');

            return redirect()->route('register')->withErrors(['mobile' => $e->userMessage()]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget('registration.mobile');
        $logger->record('web', LoginLogger::SUCCESS, $user, $request);

        return redirect()->route('member.dashboard')->with('status', __('auth.register.completed'));
    }

    public function resend(RegistrationOtpRequest $request, AccountRegistrationService $registration): RedirectResponse
    {
        try {
            $result = $registration->resend($request->validated('mobile'), $request->ip());
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->userMessage()]);
        }

        return back()->with('status', __('otp.sent', [
            'channel' => __('otp.channel.'.$result->channel),
            'destination' => $result->destinationMasked,
        ]));
    }
}
