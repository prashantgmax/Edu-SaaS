<?php

/*
|--------------------------------------------------------------------------
| EAMS application settings
|--------------------------------------------------------------------------
|
| Technical settings only. Business rules (fees, eligibility, ID formats,
| tie-breaking, ...) are NOT hardcoded here — they are configured by
| authorized administrators in later phases (docs/SRS_CLARIFICATIONS.md).
|
*/

// A whole number of days from the environment; empty or invalid = null (undecided).
$days = static function (string $key): ?int {
    $value = env($key);

    return is_numeric($value) && (string) (int) $value === trim((string) $value) && (int) $value >= 0 ? (int) $value : null;
};

return [

    // Placeholders until SRS §27 S-01 (organization's real name) is confirmed.
    // Phase 21 moves these to website_settings (admin-managed).
    'organization' => [
        'name_en' => env('ORG_NAME_EN', 'Education Association'),
        'name_hi' => env('ORG_NAME_HI', 'शिक्षा संघ'),
        'short_name' => env('ORG_SHORT_NAME', 'EAMS'),
        // PNG / JPEG inside public/, e.g. "images/logo.png". Empty = placeholder (S-01).
        'logo' => env('ORG_LOGO'),
    ],

    // UI languages (SRS §19). Code => native name shown in the switcher.
    'locales' => [
        'en' => 'English',
        'hi' => 'हिन्दी',
    ],

    // Everything is stored in UTC (config/app.php timezone). This zone is used
    // to display timestamps and to interpret schedule inputs (C-26).
    'display_timezone' => env('EAMS_DISPLAY_TIMEZONE', 'Asia/Kolkata'),

    // Country code assumed for 10-digit mobile numbers typed without one.
    'default_country_code' => env('EAMS_DEFAULT_COUNTRY_CODE', '+91'),

    // Login throttling and lockout (technical defaults, docs/SECURITY.md).
    'login' => [
        'max_attempts_per_minute' => 5,      // per identifier + IP
        'lockout_threshold' => 10,           // failures per identifier ...
        'lockout_minutes' => 15,             // ... within / for this many minutes
    ],

    // First Super Admin, created by `php artisan db:seed` (SuperAdminSeeder).
    // Read from the environment only — never hardcoded. Remove
    // SUPER_ADMIN_PASSWORD from .env after the first seed; re-seeding never
    // changes an existing account's password.
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'mobile' => env('SUPER_ADMIN_MOBILE'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    // Currency of every fee (ISO 4217). Amounts are configured by
    // administrators (membership plans, nominations) — never here.
    'currency' => env('EAMS_CURRENCY', 'INR'),

    // Location Master bulk import (Phase 5). Technical limits only; the data
    // source is a business decision (BD-44). Larger files: use
    // `php artisan eams:import-locations <file.csv>`.
    'location_import' => [
        'max_file_kb' => 2048,
        'max_rows_web' => 5000,
        'max_reported_errors' => 50,
    ],

    // Membership application (SRS §4, Phase 6). Everything here is either a
    // technical limit or an INTERIM answer to an open question — see
    // docs/SRS_CLARIFICATIONS.md §E before changing it.
    'registration' => [
        // C-17: which of the SRS §4.1 fields must be filled before submitting
        // (proposed: all). Mobile and email come from the verified account.
        'required_fields' => [
            'full_name', 'father_or_husband_name', 'date_of_birth', 'gender',
            'address', 'pin_code', 'education_qualification', 'profession',
            'institution_name', 'designation', 'experience_years',
            'profile_photo', 'identity_proof',
        ],
        // C-01 / BD-34: the account OTP verifies the mobile only when it is
        // delivered by WhatsApp. Until a WhatsApp provider is live, OTPs go by
        // email, so requiring a verified mobile would block every applicant.
        'require_verified_mobile' => (bool) env('EAMS_REQUIRE_VERIFIED_MOBILE', false),
        // C-02: a PIN code missing from the Location Master is accepted with a
        // warning ("warn") or refused ("reject").
        'unknown_pin' => env('EAMS_UNKNOWN_PIN', 'warn'),
        // C-24 (proposed): experience in whole years, 0 to this value.
        'experience_max_years' => 60,
        // Technical sanity bound for dates of birth (not an age rule — BD-02).
        'date_of_birth_after' => '1900-01-01',
        // BD-04 (format awaiting the organization): PREFIX-XXXXXXXXXX with a
        // random Crockford base-32 part, so references cannot be guessed.
        'reference_prefix' => env('EAMS_REGISTRATION_REFERENCE_PREFIX', 'REG'),
        'reference_random_length' => 10,
    ],

    // Membership status transitions (SRS §4.3). PROPOSED in the roadmap and
    // awaiting confirmation; "rejected" has none until BD-06 is decided.
    'membership' => [
        // BD-04 (format awaiting the organization): PREFIX-000001, sequential.
        'id_prefix' => env('EAMS_MEMBERSHIP_ID_PREFIX', 'MEM'),
        'id_digits' => 6,

        // C-16 (proposed): a rejection needs a reason, shown to the applicant.
        'rejection_reason_required' => true,

        // SRS §4.2: documents are verified (step 5) before approval (step 6).
        'approval_requires_verified_documents' => true,

        // Approved WhatsApp template for membership decisions (BD-34, Phase 20).
        // Empty = WhatsApp is not used for decisions; Email is.
        'decision_whatsapp_template' => env('WHATSAPP_MEMBERSHIP_DECISION_TEMPLATE'),

        // BD-05 (undecided): how long before / after the last valid day a
        // member may renew. null = renewal stays closed.
        'renewal' => [
            'opens_days_before' => $days('EAMS_RENEWAL_OPENS_DAYS_BEFORE'),
            'closes_days_after' => $days('EAMS_RENEWAL_CLOSES_DAYS_AFTER'),
        ],

        // BD-05 / C-12 (undecided): the expiry job needs the switch AND grace days.
        'expiry' => [
            'enabled' => (bool) env('EAMS_MEMBERSHIP_EXPIRY_ENABLED', false),
            'grace_days' => $days('EAMS_MEMBERSHIP_EXPIRY_GRACE_DAYS'),
        ],

        // BD-07 (undecided): fields members may edit themselves after approval.
        // Only names from MemberManagementService::SELF_EDITABLE_POOL count.
        'self_editable_fields' => [],

        'transitions' => [
            'draft' => ['submitted'],
            'submitted' => ['pending_verification'],
            'pending_verification' => ['approved', 'rejected'],
            'approved' => ['suspended', 'expired'],
            'suspended' => ['approved'],
            'expired' => ['approved'],
            'rejected' => [],
        ],
    ],

    // Member list export (Phase 10). Technical limits: larger exports run on
    // the queue; a PDF is for short lists.
    'member_export' => [
        'sync_max_rows' => 1000,
        'pdf_max_rows' => 500,
    ],

    // Member Excel import (Phase 10). Technical limits only.
    'member_import' => [
        'max_file_kb' => 5120,
        'max_rows' => 2000,
        'max_unpacked_mb' => 20,
    ],

    // Public QR verification page: fields the organization permits (BD-09,
    // proposed default). Only App\Services\Membership\CardService::PUBLIC_FIELDS
    // can ever be shown.
    'card' => [
        'verification_fields' => ['name', 'membership_id', 'status', 'validity'],
    ],

    // Upload limits (technical, adjustable). Types are checked from the file
    // content, never from the extension alone.
    'uploads' => [
        'profile_photo' => [
            'max_kb' => 2048,
            'mime_types' => ['image/jpeg', 'image/png'],
            'min_width' => 200,
            'min_height' => 200,
            'max_width' => 6000,
            'max_height' => 6000,
        ],
        'nomination_document' => [
            'max_kb' => 5120,
            'max_files' => 5,
            'mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
            'max_width' => 10000,
            'max_height' => 10000,
        ],
        'identity_proof' => [
            'max_kb' => 5120,
            'mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
            'max_width' => 10000,
            'max_height' => 10000,
        ],
    ],

    // Display formats (PHP date() syntax) used by App\Support\DateTimeDisplay.
    'formats' => [
        'date' => 'd-m-Y',
        'datetime' => 'd-m-Y h:i A',
        'time' => 'h:i A',
    ],

];
