<?php

namespace App\Http\Controllers\Public\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Auth\AccountRegistrationService;
use App\Services\Otp\OtpException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Account creation, step 1 of 2 (C-13): details + consents → OTP sent.
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('public.auth.register');
    }

    public function store(RegisterRequest $request, AccountRegistrationService $registration): RedirectResponse
    {
        try {
            $result = $registration->start($request->validated(), app()->getLocale(), $request->ip());
        } catch (OtpException $e) {
            return back()->withInput($request->safe()->except(['password', 'password_confirmation']))
                ->withErrors(['mobile' => $e->userMessage()]);
        }

        $request->session()->put('registration.mobile', $request->validated('mobile'));

        return redirect()->route('register.verify')->with('status', __('otp.sent', [
            'channel' => __('otp.channel.'.$result->channel),
            'destination' => $result->destinationMasked,
        ]));
    }
}
