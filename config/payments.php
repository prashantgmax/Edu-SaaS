<?php

/*
|--------------------------------------------------------------------------
| Payments (SRS §7, roadmap Phase 7)
|--------------------------------------------------------------------------
|
| Technical settings only. Fee amounts come from membership plans (and, in
| Phase 14, elections) — never from here and never from the browser.
| No tax lines (BD-10), no convenience fees, refunds are RECORDED only
| (BD-11), receipt number format is interim (BD-04).
|
| A payment becomes Paid only after server-side verification: checkout
| signature + gateway confirmation (captured, amount and currency match),
| or a signature-verified webhook. There is no fake/simulated gateway in the
| application; automated tests fake the HTTP calls only.
|
*/

return [

    // Approved provider (SRS §7: Razorpay or another approved provider).
    'gateway' => env('PAYMENT_GATEWAY', 'razorpay'),

    // An order not paid within this time is closed (after a final check with
    // the gateway); the member can start a new payment.
    'order_expiry_minutes' => (int) env('PAYMENT_ORDER_EXPIRY_MINUTES', 30),

    // Reconciliation (`php artisan eams:payments:reconcile`, scheduled) also
    // re-checks recently expired / failed orders for late captures.
    'reconcile_lookback_days' => (int) env('PAYMENT_RECONCILE_LOOKBACK_DAYS', 7),

    // BD-04 (format awaiting the organization): PREFIX-000001, sequential.
    'receipt_prefix' => env('EAMS_RECEIPT_PREFIX', 'RCPT'),
    'receipt_number_digits' => 6,

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
        'checkout_script' => 'https://checkout.razorpay.com/v1/checkout.js',
        'timeout' => (int) env('RAZORPAY_TIMEOUT', 15),
    ],

];
