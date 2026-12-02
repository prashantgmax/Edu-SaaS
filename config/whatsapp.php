<?php

/*
|--------------------------------------------------------------------------
| WhatsApp (Official Business API only — SRS §13)
|--------------------------------------------------------------------------
|
| The provider / BSP is business decision BD-34, so the application talks to
| a driver interface (App\Notifications\WhatsApp\WhatsAppDriver).
|
| Drivers available now:
|   log  — writes a redacted summary to the "app" log. Local/testing only.
|   fake — records messages in memory. Automated tests only.
|
| A real provider driver is added in Phase 20. App\Support\ProductionGuard
| refuses to boot in production while a log/fake driver is configured.
|
*/

return [

    'driver' => env('WHATSAPP_DRIVER', 'log'),

    'default_language' => env('WHATSAPP_DEFAULT_LANGUAGE', 'en'),

    'providers' => [
        'cloud_api' => [
            'base_url' => env('WHATSAPP_API_BASE_URL'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
            'timeout' => (int) env('WHATSAPP_TIMEOUT', 10),
        ],
    ],

    // Drivers that never deliver real messages. Not allowed in production.
    'non_production_drivers' => ['log', 'fake'],

];
