<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\SwitchLocaleRequest;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /**
     * Store the chosen UI language in the session and, for a signed-in user,
     * as their saved preference.
     */
    public function __invoke(SwitchLocaleRequest $request): RedirectResponse
    {
        $locale = $request->validated('locale');

        $request->session()->put('locale', $locale);

        $user = $request->user();
        if ($user !== null && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->save();
        }

        // Return to the previous page, but only if it is on this site (no open redirect via Referer).
        $previous = url()->previous();
        $target = str_starts_with($previous, url('/').'/') || $previous === url('/')
            ? $previous
            : route('home');

        return redirect()->to($target);
    }
}
