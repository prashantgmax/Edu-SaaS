# Architecture

Education Association Membership & Election Management System (EAMS). Created in Phase 1 (2026-11-29); updated as each phase lands. Decisions T-01 … T-11 were approved for development by the Project Owner on 2026-11-29 (see [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md#section-d--technical-decisions-needing-approval)).

## 1. Stack (SRS §21)

| Layer | Technology | Version in use | Notes |
|---|---|---|---|
| Backend | Laravel | 12.74 (framework) | C-27: Laravel 12 security support ends 24 Feb 2027 |
| Language | PHP | 8.4 (min 8.2) | Extensions: pdo_mysql, mbstring, openssl, fileinfo, gd, intl, zip, curl, sodium, bcmath |
| Database | MySQL | 8.0 (dev: 8.0.41) | InnoDB, utf8mb4 / utf8mb4_unicode_ci, session time zone UTC |
| UI | Bootstrap 5 + Bootstrap Icons | 5.3.9 / 1.13 | Built with Vite 6; no Tailwind |
| Fonts | Noto Sans + Noto Sans Devanagari | @fontsource 5.x | Self-hosted (T-09), no font CDN |
| API auth | Laravel Sanctum | 4.x | Bearer tokens only for `/api/v1` |
| PDF | DomPDF (barryvdh/laravel-dompdf) | 3.1 | Behind `PdfRenderer`; Hindi blocked on C-08 |
| Excel | Laravel Excel | — | Added in Phase 10 |
| QR | endroid/qr-code (T-05) | — | Added in Phase 9 |
| Payment | Razorpay via HTTP client (T-04) | — | Added in Phase 7 |
| Queue / cache / session | `database` drivers (T-03) | — | Supervisor + cron in production |
| Tests | PHPUnit | 11.5 | MySQL test schema `eams_testing` (T-08) |
| Code style | Laravel Pint | 1.x | `vendor/bin/pint --test` in CI |

## 2. Request flow

```
Browser (Blade + Bootstrap)              Android app (future)
   │ session cookie + CSRF                  │ Authorization: Bearer <sanctum token>
   ▼                                        ▼
routes/web.php                           routes/api.php  → prefix /api/v1, name api.v1.*
   │ web group: cookies, session,           │ api group: SetLocale (Accept-Language),
   │ CSRF, SetLocale                        │ throttle:api (60/min per user or IP)
   ▼                                        ▼
Controllers (thin: authorize → one Action/Service → view or API Resource)
   ▼
Form Requests (validation, shared web + API)  ·  Policies (RBAC + assignment, Phase 4)
   ▼
Actions / Services (all business rules)  →  Eloquent models  →  MySQL
   │
   ├─ Notifications (ChannelNotification → mail | WhatsAppChannel | database), queued
   ├─ PdfRenderer (DomPdfRenderer)
   └─ Logging (channels app/payment/security/election, redacted)
```

## 3. Directory structure

```
app/
  Console/Commands/          eams:* artisan commands (eams:pdf-sample)
  Enums/                     MembershipStatus, NominationStatus, ElectionStatus,
                             PaymentStatus, TicketStatus, NotificationChannel
    Concerns/HasTranslatedLabel.php
  Exceptions/                ApiExceptionRenderer, InsecureConfigurationException
  Http/
    Controllers/{Public,Member,Admin,Api/V1}/
    Middleware/SetLocale.php
    Requests/                Form Requests
    Resources/               API Resources
  Logging/                   RedactSensitiveData (tap), SensitiveDataProcessor
  Models/
  Notifications/
    ChannelNotification.php  base class for every notification
    Channels/WhatsAppChannel.php
    WhatsApp/                driver interface, manager, message, drivers/{Log,Fake}
  Services/ Actions/ Jobs/ Events/ Listeners/ Policies/   (filled by later phases)
  Support/                   ApiResponse, DateTimeDisplay, Mask, Organization,
                             ProductionGuard, Pdf/{PdfRenderer,DomPdfRenderer,PdfAssets,HindiPdfSample}
lang/{en,hi}/                api, auth, common, enums, errors, pagination, passwords, public, validation
resources/views/
  components/layouts/{public,member,admin,pdf}.blade.php
  components/{locale-switcher,flash}.blade.php
  partials/head.blade.php
  public/ member/ admin/ pdf/ errors/
scripts/                     setup-local-db.ps1, run-local-db-sql.ps1
docs/
```

## 4. Configuration

| File | Purpose |
|---|---|
| `config/eams.php` | Organization placeholders (S-01), UI locales, display timezone, date formats |
| `config/whatsapp.php` | WhatsApp driver (`log` / `fake` now; real provider in Phase 20, BD-34) |
| `config/logging.php` | Channels `app`, `payment`, `security`, `election`, `mail_local`, `discard`; `redact_keys` |
| `config/filesystems.php` | Disks `local` (scratch), `private` (documents), `public` (website assets) |
| `config/sanctum.php` | Token-only API: `guard = []`, `stateful = []`, expiry 10080 min (7 days) |
| `config/dompdf.php` | No remote fetches, no PHP/JS, chroot limited to fonts + public |
| `config/database.php` | MySQL utf8mb4_unicode_ci, InnoDB, session time zone `+00:00` |
| `.env.example` | Every key the app reads, no secrets |

## 5. Storage

| Disk | Root | Web-accessible | Holds |
|---|---|---|---|
| `public` | `storage/app/public` (linked to `/public/storage`) | Yes | Logo, gallery, public website assets **only** |
| `private` | `storage/app/private` | **No** (`serve` = false, no route, no link) | Identity proofs, member documents, nomination documents, support attachments, receipts, generated ID cards |
| `local` | `storage/app/local` | No | Scratch: imports, export staging, PDF samples |

Private files are streamed only through controllers that authorize the request with a policy (Phase 6 onward). Uploads get random file names; MIME type is sniffed, not trusted from the extension.

## 6. Time

- `config('app.timezone')` is **UTC**; MySQL sessions run at `+00:00`.
- Display and schedule input use `config('eams.display_timezone')` = Asia/Kolkata (C-26) through `App\Support\DateTimeDisplay` (`format()`, `toDisplay()`, `fromDisplayInput()`).
- Election windows are checked against server time, for votes again right before the commit (Phases 17, 18), never only by the scheduler.

## 7. Localization

See [LOCALIZATION.md](LOCALIZATION.md). Summary: every UI string is a translation key in `lang/en` and `lang/hi`; `SetLocale` picks the language (web: user preference → session → default; API: `Accept-Language` → token user preference → default); `tests/Unit/Localization/TranslationKeysTest` fails on any missing key or placeholder mismatch.

## 8. Notifications

- Business channels are the enum `App\Enums\NotificationChannel`: **Email, WhatsApp, Website**. There is no SMS or voice channel (SRS closing note; `NoSmsChannelTest`).
- Every notification extends `App\Notifications\ChannelNotification` (queued, 3 tries, back-off 30 s / 2 min / 10 min) and declares its business channels; `via()` maps them to Laravel drivers: Email → `mail`, Website → `database` (`notifications` table), WhatsApp → `WhatsAppChannel`.
- `WhatsAppChannel` resolves the recipient (`routeNotificationForWhatsapp`, E.164) and hands a template message to the configured `WhatsAppDriver`. Only approved templates are supported (Official Business API rule).
- Drivers now: `log` (local; logs template, language, masked number and parameter **count**, never values) and `fake` (tests). The production provider is BD-34 (Phase 20).
- Consent (C-15) and the event × channel matrix (C-04) are applied in Phase 20.

## 9. Logging

- Channels: `app` (general), `payment`, `security`, `election` — daily files, 30 days by default (`LOG_DAILY_DAYS`).
- Every channel is tapped with `RedactSensitiveData`, which masks context keys listed in `logging.redact_keys` (passwords, OTPs, tokens, signatures, **ballot selections**, confirmation references) at any depth.
- Redaction is a safety net. Code must still never pass secrets or ballot choices to a logger. The ballot insert path (Phase 17) fires no query event and throws a sanitized exception, so SQL bindings never reach logs or error trackers.
- `mail_local` captures emails when `MAIL_MAILER=log` (local only). Email OTPs (C-01 fallback) would appear there, so the `log` mailer is forbidden in production by `ProductionGuard`.

## 10. Error handling

- **API** (`/api/*` or `Accept: application/json`): `ApiExceptionRenderer` returns the envelope `{"success": false, "message": "..."}` (+ `errors` for 422) with translated messages and only safe headers (`Retry-After`, rate-limit, `Allow`). No exception class, message, SQL or trace — except a class + message hint when `APP_DEBUG=true`.
- **Web**: standalone bilingual pages `resources/views/errors/{401,403,404,405,419,429,500,503}.blade.php` with no Vite or database dependency and `noindex`.
- `dontFlash` keeps passwords and OTP codes out of the session on validation errors.

## 11. Production safety (`App\Support\ProductionGuard`)

In `APP_ENV=production` the application refuses to boot (`InsecureConfigurationException`) if any of these hold: `APP_DEBUG=true`; `APP_URL` not `https://`; mailer `log`/`array`; WhatsApp driver `log`/`fake`; `SESSION_SECURE_COOKIE` false; `SESSION_HTTP_ONLY` false. Production also forces `https` URLs and blocks destructive DB commands (`migrate:fresh`, `db:wipe`). Outside production, `Model::shouldBeStrict()` makes lazy loading (N+1), silently discarded attributes and missing attributes throw.

## 12. API conventions

- Prefix `/api/v1`, route names `api.v1.*`, stateless Sanctum bearer tokens (prefix `eams_`, 7-day expiry).
- Envelope via `App\Support\ApiResponse::success()` / `error()`.
- Rate limit `throttle:api` = 60 requests/minute per user (or IP when anonymous); stricter limits per endpoint (OTP, login, cast) come with those phases.
- No admin API unless approved.

## 13. Election-integrity principles (apply from Phase 2)

1. Ballot rows (`ballot_records`) carry no identity, no timestamps, a random UUIDv4 key from a CSPRNG — never `HasUuids` (UUIDv7) or `HasVersion4Uuids` (ordered).
2. No foreign key or Eloquent relationship from ballot tables to users, members, sessions or eligibility.
3. Ballot casting is synchronous, one transaction, never queued; selections never logged.
4. Final voter lists and results change only through authorized, audited processes (maker-checker where enabled).

5. `app/Services/Voting/Voter` and `app/Services/Voting/Ballot` never mention each other; only `BallotCastService` and `BallotBoxCheck` use both (`VotingArchitectureTest`).

Full design: `docs/VOTING_AND_BALLOT_SECRECY.md` (Phase 17).

## 14. Local development

```powershell
composer install
npm install
npm run build
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\setup-local-db.ps1      # no-op if .env already connects
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\run-local-db-sql.ps1    # only if the step above wrote SQL
php artisan migrate
php artisan test
php artisan serve
```

The DB scripts are non-destructive by default (see README "Database scripts"). `scripts/lib/db-check.php` reads the MySQL settings through Laravel itself, so `.env` quoting rules are never re-implemented in PowerShell. The SQL template only uses `CREATE … IF NOT EXISTS` and `GRANT`; `ALTER USER` is included only with `-ResetUserPassword` / `-RotatePassword`. Generated SQL carries a SHA-256 fingerprint of the password so a stale file is refused.

Current local setup (2026-11-29): `eams` and `eams_testing` created manually by the machine owner; `eams_app@localhost` has ALL PRIVILEGES on both schemas only. `eams` has all 21 migrations (Phase 1 batch 1, Phase 2 batch 2, Phase 3 batch 3) and the reference seed data; backups taken before Phases 2 and 3 in `storage/app/local/backups/`. Before migrating `eams` in future phases: take a backup, migrate, verify, record it in `DEVELOPMENT_STATUS.md`.
