<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureAccountAudience;
use App\Http\Middleware\EnsureApiMember;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SetLocale::class,
        ]);

        $middleware->api(append: [
            SetLocale::class,
        ]);

        // Per-user / per-IP API rate limit ("api" limiter in AppServiceProvider).
        $middleware->throttleApi();

        $middleware->alias([
            'account' => EnsureAccountAudience::class,
            'api.member' => EnsureApiMember::class,
            'no-store' => NoStore::class,
        ]);

        // Admin and member areas have separate sign-in pages.
        $isAdminArea = fn (Request $request): bool => $request->is('admin', 'admin/*');
        $middleware->redirectGuestsTo(fn (Request $request) => $isAdminArea($request) ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $isAdminArea($request) ? route('admin.dashboard') : route('member.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never flash secrets back into the session on validation errors.
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'new_password',
            'otp',
            'otp_code',
            'code',
            'mfa_code',
            // Choices and voting sessions (SRS §11.2).
            'choices',
            'selection',
            'selections',
            'ballot',
            'ballot_option_id',
            'voting_token',
            'confirmation',
        ]);

        // API (and any JSON request): consistent envelope, no stack traces.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => ApiExceptionRenderer::shouldRender($request)
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (ApiExceptionRenderer::shouldRender($request)) {
                return ApiExceptionRenderer::render($e, $request);
            }

            return null; // Web: Laravel renders resources/views/errors/{status}.blade.php
        });
    })->create();
