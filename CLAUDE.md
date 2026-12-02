# EAMS — working rules for Claude

Education Association Membership & Election Management System. Laravel 12 · PHP 8.4 · MySQL 8 · Bootstrap 5 · Hindi + English.

## Source of truth
- SRS text: `docs/reference/SRS_v1.0_extracted.txt` · Roadmap: `docs/reference/ROADMAP.txt`
- Open questions and decisions: `docs/SRS_CLARIFICATIONS.md` · Status: `docs/DEVELOPMENT_STATUS.md`

## Process (roadmap)
- Work strictly phase by phase: plan → implement → migrate → test → fix → security check → document → status update → next phase.
- Never invent or silently change a business rule. If undefined: make it configurable, mark it TODO, record it in `SRS_CLARIFICATIONS.md`.
- Stop and fix on: failing tests, critical security issues, anything that could compromise ballot secrecy.
- After each phase update `docs/DEVELOPMENT_STATUS.md`, `docs/REQUIREMENTS_TRACEABILITY.md` and `docs/CHANGELOG.md`.

## Non-negotiables
- National level only. Roles: Super Admin, Election Officer (assigned elections), Verification Officer (assigned tasks), Member, Candidate (derived from Member).
- Registration form = exactly the 15 SRS §4.1 fields; nomination form = exactly the 6 SRS §9 fields.
- Ballot records: no identity, no timestamps, random UUIDv4 from a CSPRNG (never `HasUuids`/`HasVersion4Uuids`), no FK/relationship to identity tables, casting synchronous and never logged.
- Communication: WhatsApp (Official Business API, with consent), Email, Website only. No SMS, no voice.
- No hardcoded UI strings (both `lang/en` and `lang/hi`), fees, dates, IDs or rules. Money is `DECIMAL(12,2)`.
- Store UTC; display Asia/Kolkata via `App\Support\DateTimeDisplay`.
- Private documents only on the `private` disk, streamed through authorized controllers.
- No Hindi text in PDFs until C-08 (PDF engine) is decided — DomPDF cannot shape Devanagari.

## Commands (PowerShell)
- Tests: `php artisan test` (MySQL schema `eams_testing`)
- Style: `vendor/bin/pint` (CI runs `pint --test`)
- Assets: `npm run build`
- New shells need PATH refreshed after the winget PHP install:
  `$env:Path = [Environment]::GetEnvironmentVariable('Path','Machine') + ';' + [Environment]::GetEnvironmentVariable('Path','User')`
- `.env` and generated SQL must be UTF-8 **without BOM** (PowerShell 5.1 `Set-Content -Encoding utf8` adds a BOM).
- Local MySQL was set up manually by the user; `.env` `DB_PASSWORD` is theirs (quoted). Never rewrite it. `scripts/setup-local-db.ps1` is a no-op while `.env` connects; never print the password (use `scripts/lib/db-check.php`, which outputs only a hash unless `--print-password`).
