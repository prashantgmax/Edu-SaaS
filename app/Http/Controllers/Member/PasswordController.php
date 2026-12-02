<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\ChangePasswordRequest;
use App\Models\User;
use App\Services\Auth\AuthenticationFailed;
use App\Services\Auth\LoginThrottled;
use App\Services\Auth\PasswordChangeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * "Password Management" (SRS §6).
 */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('member.password.edit');
    }

    public function update(ChangePasswordRequest $request, PasswordChangeService $passwords): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        try {
            $passwords->change($user, $request->validated('current_password'), $request->validated('password'), $request);
        } catch (AuthenticationFailed) {
            return back()->withErrors(['current_password' => __('member.password.wrong')]);
        } catch (LoginThrottled $e) {
            return back()->withErrors(['current_password' => __('member.password.throttled', ['minutes' => (int) ceil($e->retryAfterSeconds / 60)])]);
        }

        return redirect()->route('member.password.edit')->with('status', __('member.password.changed'));
    }
}
