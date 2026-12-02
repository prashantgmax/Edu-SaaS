<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the UI language (en / hi) for the request.
 *
 * Web:  signed-in user's saved preference → session choice → default.
 * API:  Accept-Language header → token user's preference → default.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        App::setLocale($locale);
        Carbon::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        return array_keys((array) config('eams.locales', ['en' => 'English']));
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && in_array($locale, self::supported(), true);
    }

    /**
     * Supported locale requested by the Accept-Language header, if any.
     */
    public static function fromAcceptLanguage(Request $request): ?string
    {
        if (! $request->headers->has('Accept-Language')) {
            return null;
        }

        $preferred = $request->getPreferredLanguage(self::supported());

        return self::isSupported($preferred) ? $preferred : null;
    }

    private function resolve(Request $request): string
    {
        $default = (string) config('app.locale', 'en');

        if ($request->is('api/*')) {
            $headerLocale = self::fromAcceptLanguage($request);
            if ($headerLocale !== null) {
                return $headerLocale;
            }

            $userLocale = $request->user('sanctum')?->locale;

            return self::isSupported($userLocale) ? $userLocale : $default;
        }

        $userLocale = $request->user()?->locale;
        if (self::isSupported($userLocale)) {
            return $userLocale;
        }

        if ($request->hasSession()) {
            $sessionLocale = $request->session()->get('locale');
            if (is_string($sessionLocale) && self::isSupported($sessionLocale)) {
                return $sessionLocale;
            }
        }

        return self::isSupported($default) ? $default : 'en';
    }
}
