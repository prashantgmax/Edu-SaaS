# Education Association — Membership & Election Management System (EAMS)

National-level membership and election management for an education association / teachers' association, built to SRS v1.0 and the phase-wise roadmap.

- **Stack:** Laravel 12 · PHP 8.4 · MySQL 8 (utf8mb4) · Bootstrap 5 · Sanctum · DomPDF · Vite
- **Languages:** Hindi and English
- **Scope:** National level only (no State / District / Block structure)

Development happens strictly phase by phase. Current status: [docs/DEVELOPMENT_STATUS.md](docs/DEVELOPMENT_STATUS.md).

## Documentation

| Document | Purpose |
|---|---|
| [docs/PROJECT_AUDIT.md](docs/PROJECT_AUDIT.md) | Phase 0 audit, risks, recommended architecture, database plan |
| [docs/SRS_CLARIFICATIONS.md](docs/SRS_CLARIFICATIONS.md) | Open SRS questions (C-xx), undefined business rules (BD-xx), sign-off items (S-xx), technical decisions (T-xx) |
| [docs/REQUIREMENTS_TRACEABILITY.md](docs/REQUIREMENTS_TRACEABILITY.md) | SRS section → requirement → phase → test |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | How the application is put together |
| [docs/LOCALIZATION.md](docs/LOCALIZATION.md) | Hindi/English rules, Hindi PDF spike (C-08) |
| [docs/DATABASE.md](docs/DATABASE.md) | Tables, constraints, ballot separation, seeders |
| [docs/VOTING_AND_BALLOT_SECRECY.md](docs/VOTING_AND_BALLOT_SECRECY.md) | Casting, sealing, leakage controls, residual risks |
| [docs/SECURITY.md](docs/SECURITY.md) | Authentication, OTP, sessions, authorization, audit |
| [docs/RBAC.md](docs/RBAC.md) | Roles, role × permission matrix, assignment scope, escalation guards |
| [docs/API.md](docs/API.md) | REST API v1 |
| [docs/CHANGELOG.md](docs/CHANGELOG.md) | Changes per phase |

## Local setup (Windows / PowerShell)

Requirements: PHP 8.2+ (8.4 recommended) with `pdo_mysql, mbstring, openssl, fileinfo, gd, intl, zip, curl, sodium`; Composer 2; Node 20+; MySQL 8.

```powershell
composer install
npm install
npm run build
Copy-Item .env.example .env
php artisan key:generate
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\setup-local-db.ps1
php artisan migrate
php artisan test
php artisan serve
```

### Database scripts (safe to re-run)

| Script | What it does |
|---|---|
| `scripts\setup-local-db.ps1` | Checks whether the `.env` credentials already reach `eams` and `eams_testing`. **If they do, it changes nothing.** Otherwise it writes `database\sql\create_local_databases.local.sql` (git-ignored). It never replaces an existing `DB_PASSWORD` and reads it exactly as Laravel does (quoted values are fine). |
| `scripts\run-local-db-sql.ps1` | Runs that generated file once as MySQL root (you type the root password). Refuses a stale file, shows the plan first, and asks for `YES` before any password change. Deletes the file on success. |

Options for `setup-local-db.ps1`: `-DryRun` (report only), `-Force` (generate SQL even when working, e.g. to re-add grants; no password change), `-ResetUserPassword` (set the MySQL password to the `.env` value), `-RotatePassword` (new random password into `.env` + reset). `run-local-db-sql.ps1 -CheckOnly` validates without calling mysql.

If you created the databases and user yourself and `php artisan migrate` works, you don't need either script.

### Online payments (optional)

Payments stay switched off until `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` are set in `.env` (test keys `rzp_test_…` locally only — production refuses them). The webhook URL is `{APP_URL}/api/webhooks/razorpay`. Scheduled jobs (payment reconciliation every 15 minutes, election steps every minute, cleanup of temporary member files, the expiry job once it is switched on) need the scheduler, and large exports, imports and emails need `php artisan queue:work`: `php artisan schedule:work` locally, a cron / Task Scheduler entry for `php artisan schedule:run` on servers. Details: `docs/SECURITY.md` §9d, `docs/API.md`.

## Ground rules

- Never change an SRS business rule silently; anything undefined is configurable and recorded in `docs/SRS_CLARIFICATIONS.md`.
- One eligible voter = one vote per contest; a ballot must never be linkable to a member.
- No hardcoded UI text, fees, dates, IDs or election rules.
- No fake payment success, no fake OTP and no log/fake WhatsApp driver in production (the app refuses to boot).
