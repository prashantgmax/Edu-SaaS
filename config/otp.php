<?php

/*
|--------------------------------------------------------------------------
| One-time passwords (roadmap Phase 3, docs/SECURITY.md §OTP)
|--------------------------------------------------------------------------
|
| Technical defaults — configurable. OTPs are 6 digits, stored only as an
| HMAC, single use, bound to a purpose (and context for step-up), never
| logged and never returned by any API. There is no master OTP or bypass.
|
| Channels (C-01): SMS and voice are excluded. Channels are tried in order;
| WhatsApp is used only with the user's consent (C-15) and a real Official
| Business API driver, otherwise the next channel (Email) is used.
| "fake" records codes in memory for automated tests and is refused outside
| the local/testing environments (also by ProductionGuard).
|
*/

return [

    'length' => 6,

    'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),

    // Sends per destination (mobile / email / account) per rolling 24 hours.
    'daily_limit_per_destination' => (int) env('OTP_DAILY_LIMIT_PER_DESTINATION', 10),

    // Sends per client IP per 24 hours.
    'daily_limit_per_ip' => (int) env('OTP_DAILY_LIMIT_PER_IP', 30),

    'channels' => array_values(array_filter(array_map('trim', explode(',', (string) env('OTP_CHANNELS', 'whatsapp,email'))))),

    // Approved WhatsApp authentication template (BD-34). Parameters: [code, minutes].
    'whatsapp_template' => env('OTP_WHATSAPP_TEMPLATE', 'eams_otp'),

    // Channels that never deliver real messages.
    'non_production_channels' => ['fake'],

];
