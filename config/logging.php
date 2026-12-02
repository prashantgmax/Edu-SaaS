<?php

use App\Logging\RedactSensitiveData;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Processor\PsrLogMessageProcessor;

/*
| Every file channel is tapped with RedactSensitiveData, which masks values
| whose context key matches `redact_keys` below. This is a safety net only:
| code must still never pass OTPs, passwords, tokens or ballot selections to
| a logger in the first place (docs/ARCHITECTURE.md §Logging).
*/
$redact = [RedactSensitiveData::class];

return [

    'default' => env('LOG_CHANNEL', 'stack'),

    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => env('LOG_DEPRECATIONS_TRACE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redacted context keys (case-insensitive, matched at any depth)
    |--------------------------------------------------------------------------
    */

    'redact_keys' => [
        // Credentials and secrets
        'password', 'password_confirmation', 'current_password', 'new_password',
        'secret', 'client_secret', 'api_key', 'access_token', 'refresh_token',
        'token', 'plain_text_token', 'authorization', 'cookie', 'set-cookie',
        'x-csrf-token', 'x-xsrf-token', '_token', 'remember_token',
        'webhook_secret', 'razorpay_signature', 'signature', 'key_secret',
        // One-time passwords and MFA
        'otp', 'otp_code', 'code', 'mfa_code', 'totp', 'recovery_code',
        // Ballot secrecy — selections must never reach any log
        'selection', 'selections', 'ballot', 'ballot_option_id',
        'ballot_option_ids', 'choice', 'choices', 'vote', 'votes',
        'candidate_choice',
        // Vote confirmation reference (voter side only, C-14)
        'confirmation_reference', 'confirmation_references',
        // Voting sessions
        'voting_token', 'session_token', 'voting_session', 'x-voting-session', 'confirmation',
    ],

    'channels' => [

        'stack' => [
            'driver' => 'stack',
            'channels' => explode(',', (string) (env('LOG_STACK') ?: 'app')),
            'ignore_exceptions' => false,
        ],

        // General application log.
        'app' => [
            'driver' => 'daily',
            'path' => storage_path('logs/app.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 30),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        // Payment gateway events (order created, verified, webhook, reconciliation).
        'payment' => [
            'driver' => 'daily',
            'path' => storage_path('logs/payment.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 30),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        // Authentication, OTP abuse, MFA, authorization failures, rate limits.
        'security' => [
            'driver' => 'daily',
            'path' => storage_path('logs/security.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 30),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        // Election operations. NEVER ballot selections or anything linking a voter to a choice.
        'election' => [
            'driver' => 'daily',
            'path' => storage_path('logs/election.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 30),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        // Local development mail capture (MAIL_MAILER=log). Not allowed in production.
        'mail_local' => [
            'driver' => 'daily',
            'path' => storage_path('logs/mail.log'),
            'level' => 'debug',
            'days' => 7,
            'replace_placeholders' => true,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'days' => env('LOG_DAILY_DAYS', 30),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'with' => [
                'stream' => 'php://stderr',
            ],
            'processors' => [PsrLogMessageProcessor::class],
            'tap' => $redact,
        ],

        'syslog' => [
            'driver' => 'syslog',
            'level' => env('LOG_LEVEL', 'debug'),
            'facility' => env('LOG_SYSLOG_FACILITY', LOG_USER),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        'errorlog' => [
            'driver' => 'errorlog',
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
            'tap' => $redact,
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        // Used by the automated test suite (phpunit.xml LOG_STACK=discard).
        'discard' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

    ],

];
