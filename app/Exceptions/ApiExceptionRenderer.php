<?php

namespace App\Exceptions;

use App\Http\Middleware\SetLocale;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception on /api/* (or JSON requests) as the standard
 * envelope, with translated messages and no stack traces.
 *
 * Model names, SQL, file paths and exception messages are never exposed,
 * except a class + message hint when APP_DEBUG is true (never in production —
 * ProductionGuard forbids debug there).
 */
final class ApiExceptionRenderer
{
    public static function shouldRender(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        // Unmatched routes (404/405) never run the "api" middleware group, so
        // apply Accept-Language here too; matched routes resolve it identically.
        $locale = SetLocale::fromAcceptLanguage($request);
        if ($locale !== null) {
            App::setLocale($locale);
        }

        if ($e instanceof ValidationException) {
            return ApiResponse::error(__('api.validation_failed'), $e->status, $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error(__('api.unauthenticated'), 401);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return ApiResponse::error(self::messageFor($status), $status, [], self::safeHeaders($e->getHeaders()));
        }

        $response = ApiResponse::error(__('api.server_error'), 500);

        if ((bool) config('app.debug')) {
            $data = $response->getData(true);
            $data['debug'] = ['exception' => get_class($e), 'message' => $e->getMessage()];
            $response->setData($data);
        }

        return $response;
    }

    private static function messageFor(int $status): string
    {
        return match (true) {
            $status === 401 => __('api.unauthenticated'),
            $status === 403 => __('api.forbidden'),
            $status === 404 => __('api.not_found'),
            $status === 405 => __('api.method_not_allowed'),
            $status === 429 => __('api.too_many_requests'),
            $status === 503 => __('api.service_unavailable'),
            $status >= 500 => __('api.server_error'),
            default => __('api.http_error'),
        };
    }

    /**
     * Keep only headers a client needs (rate-limit / retry / allow).
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, string>
     */
    private static function safeHeaders(array $headers): array
    {
        $allowed = ['retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset', 'allow'];
        $safe = [];

        foreach ($headers as $name => $value) {
            if (in_array(strtolower((string) $name), $allowed, true)) {
                $safe[(string) $name] = is_array($value) ? implode(', ', $value) : (string) $value;
            }
        }

        return $safe;
    }
}
