<?php

namespace App\Http\Controllers\Public\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Services\Auth\PasswordResetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Forgot password: always the same response, whether or not the account exists.
 */
class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('public.auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request, PasswordResetService $reset): RedirectResponse
    {
        $reset->requestCode($request->validated('identifier'), $request->ip());

        $request->session()->put('password_reset.identifier', $request->validated('identifier'));

        return redirect()->route('password.reset')->with('status', __('auth.passwords.sent_generic'));
    }
}
