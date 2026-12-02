<?php

use App\Http\Controllers\Api\RazorpayWebhookController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ResultController;
use App\Http\Controllers\Api\V1\VotingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API v1 — /api/v1 (future Android app, SRS §24)
|--------------------------------------------------------------------------
|
| Stateless, Sanctum bearer tokens, JSON envelope (App\Support\ApiResponse),
| Accept-Language for en/hi. Endpoints are added with each phase and
| consolidated in Phase 25 (docs/API.md, docs/openapi.yaml).
|
| No admin endpoints unless approved (the admin panel is web-only).
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register');
        Route::post('/send-otp', [AuthController::class, 'sendOtp'])->middleware('throttle:otp-send')->name('send-otp');
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify')->name('verify-otp');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset')->name('forgot-password');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:otp-verify')->name('reset-password');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum')->name('logout');
    });

    // Published election results, SRS §12 (Phase 19). Public, as on the website.
    Route::get('/results', [ResultController::class, 'index'])->name('results.index');
    Route::get('/results/{code}', [ResultController::class, 'show'])->where('code', '[A-Z0-9][A-Z0-9-]{2,39}')->name('results.show');

    // Online voting, SRS §11 (Phase 18).
    Route::prefix('voting')->name('voting.')->middleware(['auth:sanctum', 'api.member', 'no-store', 'throttle:voting'])->group(function (): void {
        Route::get('/elections', [VotingController::class, 'elections'])->name('elections');
        Route::prefix('elections/{code}')->where(['code' => '[A-Z0-9][A-Z0-9-]{2,39}'])->group(function (): void {
            Route::post('/code', [VotingController::class, 'sendCode'])->middleware('throttle:voting-code')->name('code');
            Route::post('/session', [VotingController::class, 'openSession'])->middleware('throttle:voting-code')->name('session');
            Route::get('/ballot', [VotingController::class, 'ballot'])->name('ballot');
            Route::post('/confirm', [VotingController::class, 'confirm'])->name('confirm');
            Route::post('/cast', [VotingController::class, 'cast'])->name('cast');
        });
    });
});

// Payment gateway webhook (Phase 7): signature-authenticated, idempotent, no session.
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:webhooks')->name('webhooks.razorpay');
