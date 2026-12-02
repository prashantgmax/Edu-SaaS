<?php

/*
|--------------------------------------------------------------------------
| Election results (SRS §12, §13, roadmap Phase 19)
|--------------------------------------------------------------------------
|
| Interim answers to open questions — see docs/SRS_CLARIFICATIONS.md §E.
|
*/

return [

    // SRS §13 "Result Published — WhatsApp / WhatsApp / Website" (C-04). Website
    // always; WhatsApp with an approved template, consent and a real driver
    // (BD-34); Email stays off until C-04 is confirmed.
    'published_email' => (bool) env('RESULTS_PUBLISHED_EMAIL', false),
    'published_whatsapp_template' => env('WHATSAPP_RESULT_PUBLISHED_TEMPLATE'),

];
