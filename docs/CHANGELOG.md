# Changelog

All notable changes, per roadmap phase. Dates are absolute (YYYY-MM-DD).

## Phase 19 — Vote Counting & Election Results (2026-12-02)

### Added
- `App\Services\Results`: `ResultService` (count, verification), `ResultCalculator`, two-person actions `tie_resolve`, `result_approve`, `result_publish`.
- Results page per election in the admin panel; public pages `/results`, `/results/{code}`, result PDF `/results/{code}/pdf`; API `/api/v1/results`.
- `ResultPublished` notification, `NotifyResultPublished` job; `config/results.php` (`RESULTS_PUBLISHED_EMAIL`, `WHATSAPP_RESULT_PUBLISHED_TEMPLATE`).
- `lang/{en,hi}/election_results.php`, `lang/hi.json` (page-number bar in Hindi); "Election Results" in the public menu.
- 50 new tests.

### Changed
- Counted numbers and published results can no longer be changed or deleted through the application.
- Election Results on the member dashboard link to the published result.
- The public menu folds into the menu button below 1200 px width.

## Phase 18 — Online Voting (2026-12-02)

### Added
- Voting pages `/member/voting/{code}` and API `/api/v1/voting/*`; `VotingFlow`, `BallotConfirmation`, `VoteReceipt`, `Padding`.
- `VotingStarted` and `VoteRecorded` notifications, `NotifyVotingStarted` job.
- Idle time of voting sessions (`VOTING_IDLE_MINUTES`); `VOTING_CONFIRMATION_EMAIL`, `VOTING_STARTED_EMAIL`, `WHATSAPP_VOTING_STARTED_TEMPLATE`.
- Middleware `no-store` and `api.member`; rate limits `voting` and `voting-code` per account.
- 48 new tests.

### Changed
- The confirmation reference is made from the random key of the submission, so that the same submission sent twice gets the same one.
- Signing out (website or API) ends voting sessions.
- Step-up codes for voting do not count against the daily limit per internet address (voters at one school share one); the limits per account stay.
- `Hmac` hides its value in error traces.

## Phase 17 — Ballot Secrecy Architecture (2026-12-01)

### Added
- `App\Services\Voting`: `BallotCastService`, `BallotPaper`, `BallotBoxCheck`, `SecrecyCheck`; voter side `VoterEligibilityService`, `VotingSessionService`, `ParticipationLedger`, `ConfirmationReference`; ballot side `AnonymousBallotStore`, `BallotIntegrity`, `BallotBoxSealService`.
- Commands `eams:voting:secrecy-check` and `eams:voting:check-boxes`.
- `config/voting.php` (`VOTING_SESSION_MINUTES`, `VOTING_INTEGRITY_KEY`, `VOTING_LIVE_TALLIES`), `lang/{en,hi}/voting.php`, `database/sql/ballot_protection.sql`, `docs/VOTING_AND_BALLOT_SECRECY.md`.
- 74 new tests.

### Changed
- Closing voting seals every ballot box in the same transaction and checks them afterwards.
- In production voting does not open on a server that fails the secrecy check.
- A recorded participation, a ballot box seal and a ballot option can no longer be changed or deleted through the application.
- Choices and voting tokens are never flashed to the session; voting and session tokens are redacted in logs.

## Phase 16 — Voter Management (2026-12-01)

### Added
- `VoterRules`, `VoterEligibilityCheck`, `VoterListService`, `VoterLists`; voter list pages per election; `GenerateVoterList`.
- Two-person actions `voter_list_approve`, `voter_list_publish`, `voter_list_freeze`, `voter_list_amend`.
- Voter list export (`VoterListExportService`, `ExportVoterList`); comparison of versions; own entry on the member's election list.
- Election rules `voter_validity_required` and `voter_fee_check`; `config/elections.php` `voter_list`.
- 46 new tests.

### Changed
- Voting opens only if the frozen voter list matches its check value.
- Voter list versions and entries can no longer be changed or deleted through the application, except for the steps.
- `eams:member-files:prune` also deletes voter list exports.
- An approval request whose record does not fit its action is invalid instead of causing an error page.

## Phase 15 — Nomination Scrutiny, Withdrawal & Final Candidate List (2026-12-01)

### Added
- Nomination review queue and page, document check, approve / reject, assignment of Verification Officers; `NominationReviewService`, `NominationDecision`.
- Candidate withdrawal (`NominationService::withdraw`); candidates page per election; `ElectionLifecycle::completeScrutiny`, `scrutinyOpen`, `withdrawalOpen`.
- `PublishFinalCandidatesAction` (second two-person action) with ballot options; `CandidateList`; public pages `/candidates`, `/candidates/{code}`.
- `EAMS_PUBLIC_CANDIDATE_FIELDS`, `WHATSAPP_NOMINATION_DECISION_TEMPLATE`.
- 48 new tests.

### Changed
- A fee confirmed after scrutiny was completed is flagged, never submitted.
- Lock order for nominations, payments and reviews: election (shared), nomination, member.
- Election Officers and Verification Officers see the menu "Nominations".
- Hindi: one word for candidate.

## Phase 14 — Candidate Nomination (2026-11-30)

### Added
- Nomination form, detail page, documents and fee payment for members; `NominationService`, `NominationStatusMachine`, `NominationFeeHandler`, `NominationSubmitted`.
- Nomination fees per election and post (`PUT /admin/elections/{id}/fees`, `NominationFee`, `ElectionService::setFees`, lock `fees`).
- `ManifestoHtml` with `symfony/html-sanitizer` ~7.4 (T-06); `NominationNumber`; `EAMS_NOMINATION_ID_PREFIX`, `WHATSAPP_NOMINATION_SUBMITTED_TEMPLATE`.
- 83 new tests.

### Changed
- Publication needs a decided nomination fee for every post; the fees are part of the approval.
- Hindi times of day: पूर्वाह्न / अपराह्न instead of Carbon's wording.
- The election list offers "Apply for nomination" only where the member can apply.

## Phase 13 — Election Management (2026-11-30)

### Added
- Election create / edit, posts and seats, election rules, publication request, status history; `config/elections.php`; `EAMS_ELECTION_*`, `WHATSAPP_ELECTION_ANNOUNCEMENT_TEMPLATE`.
- `ElectionLifecycle`, `ElectionService`, `PublishElectionAction` (first real two-person action), `ElectionSchedule`, `ElectionLocks`, `ElectionRules`; `eams:elections:advance`.
- `AnnounceElection` / `ElectionAnnouncement`; public pages `/elections`, `/election-schedule`, `/elections/{code}`.
- 59 new tests.

### Changed
- Approval handlers are registered by class and created when needed; an approval names its action.
- Header wrapping rule limited to small screens.

## Phase 12 — Maker-Checker Framework (2026-11-30)

### Added
- Two-person approval: `ApprovalService`, `ApprovableAction`, `ApprovalActions`, `ApprovalContext`, `Fingerprint`; `config/approvals.php`; `EAMS_APPROVAL_SWITCHED_OFF`, `EAMS_APPROVAL_EXPIRES_AFTER_HOURS`.
- Approval queue and detail screens, menu "Approvals", overview in Settings; `eams:approvals:expire`.
- 32 new tests, including real parallel processes.

### Changed
- `ApprovalRequest`: content immutable, closed requests final, never deleted.
- Confirmation prompts also work on single buttons (`data-confirm`).
- Election Officers see the menu "Approvals" (their own elections).

## Phase 11 — Member Dashboard (2026-11-30)

### Added
- Member dashboard and menu with the fourteen SRS §6 items; profile, profile edit, membership, receipts, elections, nominations, voting status, results, notifications, password and support pages.
- `PasswordChangeService` (login log event `password_changed`), `MemberElections` (voter side only), `lang/*/member.php`.
- 32 new tests.

### Changed
- Members can edit opened fields only while Approved; the free-text designation follows the designation (BD-07, C-24).
- The old menu entries "Membership application" and "Payments" are replaced by the SRS items; the application is reached from the dashboard and My Membership.

### Fixed
- Side menu squeezed on desktop widths (member and admin); long organization names widened phone pages.

## Phase 10 — Membership Management (2026-11-30)

### Added
- Member list (general search + status, C-05), profile page with periods, payments and history; menu "Members".
- Suspend / reactivate and profile correction (audited with old and new values and a reason).
- Membership renewal (`/member/renewal`, `RenewalFeeHandler`) and expiry job `eams:memberships:expire` — both off until BD-05 is decided.
- Member Excel import (template, dry run, all-or-nothing, queued) and export to Excel / CSV / PDF; `eams:member-files:prune`.
- `maatwebsite/excel` 3.1.70 (SRS §21) with `phpoffice/phpspreadsheet` 1.30.9; `EAMS_RENEWAL_*`, `EAMS_MEMBERSHIP_EXPIRY_*` keys.
- 71 new tests.

### Changed
- Verification Officers see the menu "Members" (assigned applications only).
- Payment pages and failure emails lead back to what was being paid (application or renewal).
- `DB_QUEUE_RETRY_AFTER` default 960 s (longer than the longest job).

## Phase 9 — Digital Membership Card & QR Verification (2026-11-30)

### Added
- Membership card issued on approval; member card page (Hindi and English, printable), English-only PDF (C-08).
- Public QR verification `/verify/{token}`: live status, permitted fields only (BD-09), rate-limited, not indexed.
- Admin: generate a new card, revoke with reason (audited).
- `endroid/qr-code` 6.0.9 (T-05); `ORG_LOGO`; `eams.card.verification_fields`.
- 15 new tests.

### Not done
- Hindi card PDF: waits for C-08 (asked 2026-11-30, no preference given).

## Phase 8 — Membership Verification & Approval (2026-11-30)

### Added
- Verification queue (Submitted / Pending Verification; officers see only assigned applications), assignment by Super Admin, start verification, per-document check, approve, reject with reason.
- Approval: Membership ID `MEM-000001` (BD-04 interim), membership period with plan snapshot and expiry (BD-45 interim), payment linked, history, audit, decision notification (Email; WhatsApp only with consent, template and a real driver).
- Applicants see Membership ID and validity, or the rejection reason.
- `ConcurrentApprovalTest`: real parallel PHP processes against InnoDB.

### Changed
- Administrators cannot open Draft applications or their documents; a Verification Officer's access ends with the decision.

### Fixed (defects in Phase 7)
- **Fee bypass:** a registration payment counted for whatever plan was selected. A cheap order that expired and was captured late could submit an application switched to an expensive plan. Payments now count only for the plan they were made for; other money is recorded and flagged `plan_changed`.
- **Deadlock** in `Sequence` when several transactions used a counter for the first time (receipts, Membership IDs): failed requests, no duplicates. Now one atomic upsert plus deadlock retry.
- Captures for the same application are serialized, so a simultaneous double payment is always flagged.
- Payment messages no longer claim "no money was taken" or promise a refund (not known / BD-11).
- Payment notifications use only the SRS §13 channels (Email now); Website removed.

## Phase 7 — Membership Payment System (2026-11-29)

### Added
- `PaymentGatewayInterface` + `RazorpayGateway` (REST via Laravel HTTP client, own HMAC-SHA256 checks, no SDK — T-04); `config/payments.php`; `RAZORPAY_*`, `PAYMENT_*`, `EAMS_RECEIPT_PREFIX` env keys.
- `PaymentService`: server-calculated amounts, one open order per payable, order reuse / replacement, checkout options, callback (signature + gateway confirmation), webhook (signature, idempotent by event id), idempotent row-locked apply (captured / authorized / failed), amount + currency check, late-capture and duplicate-capture handling with review flags, reconciliation and order expiry.
- Registration fee online: "Pay" on the application review, checkout page with the provider's widget, automatic submission of the application once the fee is confirmed (`RegistrationFeeHandler`, `membership_payments`).
- Automatic receipts (`RCPT-000001`, sequential via `id_sequences` — BD-04 interim), online receipt page and English-only PDF (C-08).
- Refund records by administrators (BD-11: recorded only), audited.
- Payment notifications (success / failure) by Email.
- Member payment history; admin payments list (filters, needs-review), detail (flags, gateway events, refunds), re-check with the gateway (audited), receipt download, payment report.
- `php artisan eams:payments:reconcile`, scheduled every 15 minutes (`routes/console.php`); `webhooks` rate limiter; `POST /api/webhooks/razorpay`.
- `ProductionGuard` refuses Razorpay test keys in production; `key_secret` added to the log redaction list.
- `App\Support\{RandomCode, Sequence}`, `Money::toMinorUnits()/fromMinorUnits()`; `lang/{en,hi}/payments.php`.
- 38 new tests.

### Changed
- Application review shows the payment step; the fee message no longer says payment is coming soon.
- Admin and member menus gain Payments.

## Phase 6 — Member Registration (2026-11-29)

### Added
- Membership application in the member area (C-13): one Draft per account, saved step by step and resumable — personal information (SRS §4.1 fields 1–4, 7–13; mobile and email from the verified account), documents (profile photo, identity proof), membership plan, review, submit.
- Submission checks (C-17 required fields, active plan, registration fee paid when it applies, optional verified-mobile switch, unknown-PIN policy) and a Registration Reference `REG-XXXXXXXXXX` from a CSPRNG (BD-04 interim).
- `MembershipStatusMachine`: configurable transition map (roadmap proposal; nothing leaves Rejected, BD-06) writing every change — and the Draft's creation — to `membership_status_history`.
- `PrivateFileStore`: private disk, random names, content sniffing, image decoding, PDF signature check, photo re-encoding (metadata removed, EXIF orientation applied via `JpegOrientation`), safe streaming headers, PDFs as attachments.
- Document access: applicant (own files only) and, in the admin panel, Super Admin or the assigned Verification Officer (`MemberPolicy::viewDocuments`, audited `member.document_viewed`).
- Registration-fee gate (`RegistrationPayment`): paid plans submit only after a server-confirmed payment; plan fixed once a payment is open.
- `App\Rules\PersonName`; `validation.person_name`; `lang/{en,hi}/membership.php`; member menu entry and dashboard status card; `uploads` rate limiter.
- Config `eams.registration`, `eams.membership.transitions`, `eams.uploads`; `.env.example` gains `EAMS_CURRENCY`, `EAMS_REQUIRE_VERIFIED_MOBILE`, `EAMS_UNKNOWN_PIN`, `EAMS_REGISTRATION_REFERENCE_PREFIX`.
- 37 new tests.

### Changed
- Member dashboard shows the application status instead of the placeholder text.
- No database migration in this phase.

## Phase 5 — Master Data, Location Master & Membership Plans (2026-11-29)

### Added
- Masters screen (`masters.manage`): Gender, Education Qualification, Profession, Designation — add, edit both labels, display order, activate / deactivate, delete only when unused; saving a placeholder confirms it (BD-41); `MasterOption::optionsFor()` keeps an inactive value selectable on the record that already has it.
- Location Master screens (`locations.manage`): browse state → district → PIN code, search, add, rename, activate / deactivate, delete only when unused; re-adding a deleted place restores it; `Location::lookupPin()` for address reference (C-02).
- Location CSV import (web, up to 5,000 rows) and `php artisan eams:import-locations <file> [--dry-run]` — all-or-nothing, idempotent, line-numbered errors, empty template download.
- Membership plans screen (`plans.manage`): code, names, descriptions, registration fee, annual / renewal fee, optional validity, display order, activate / deactivate, delete only when unused. Zero fee supported; `MembershipPlan::feeFor()`, `requiresPayment()`, `snapshot()`.
- Migration `2026_11_29_230100_add_integrity_rules_to_locations_table`: unique names per parent (generated key), CHECK level, parent rule and PIN format.
- `App\Support\Money` (bcmath, no floats), `App\Rules\SafeLabel` (no control characters, no leading formula characters).
- Every master, location, import and plan change audited with old / new values.
- `EAMS_CURRENCY` (default INR) and `eams.location_import` limits in `config/eams.php`; `data-confirm` prompt for delete buttons.
- Translations (English / Hindi) for all new screens; `validation.safe_label`, `validation.money`.
- BD-44 (location data source) and Phase 5 interim rows in `SRS_CLARIFICATIONS.md` §E.
- 48 new tests.

### Changed
- Admin sidebar highlights the section for sub-pages (edit, create).

### Applied
- `eams`: backed up, then migration `2026_11_29_230100` ran (batch 5) — only the (empty) `locations` table gained its key and CHECK constraints.

### Fixed
- Audit payloads no longer use the key `code` for business codes — it is on the redaction list for OTPs, so master / plan / location codes were stored as redacted. They are now `option_code`, `plan_code`, `location_code`.

## Phase 4 — RBAC, Central Administration & Audit Foundation (2026-11-29)

### Added
- Permission resolution from the role (`Gate::before`, active administrators only, no blanket bypass); `User::hasPermission()`, `hasRole()`, `isSuperAdmin()`; `App\Support\Rbac\PermissionCatalog`.
- Assignment-scoped policies: `ElectionPolicy` (Election Officer → assigned elections), `MemberPolicy` and `NominationPolicy` (Verification Officer → assigned tasks; members → own records). Guard-independent (web + API).
- `AssignmentService`: manual Election Officer ↔ election and Verification Officer ↔ task assignment, revocation (rows kept), scoped election queries.
- `AdminUserService`: create administrators (random unknown password; first password via OTP reset), edit name / mobile / role, deactivate (ends all sessions and tokens), reactivate, reset sign-in verification; last-active-Super-Admin and self-action guards.
- `RoleService`: edit officer role permissions with escalation guards (fixed Super Admin, no member grants, no own-role edits, no granting unheld permissions, catalog slugs only).
- `AuditLogger` → `admin_activity_logs` (+ `election_audit_logs` for election entries), redacting secrets.
- Admin screens: Administrators, Roles & permissions, Elections (scoped list, detail, assign / revoke officers), Settings (read-only skeleton); permission-filtered menu; Bootstrap pagination.
- Proposed default grants for Election / Verification Officer (`config/rbac.php` → `default_grants`, BD-42); data migration `2026_11_29_220100_apply_proposed_default_role_grants` for existing databases (empty roles only).
- "Forgot password?" link on the admin sign-in page.
- `lang/{en,hi}/admin.php`, `lang/{en,hi}/rbac.php`.
- `docs/RBAC.md`; `SECURITY.md` §9a; BD-42, BD-43 and Phase 4 rows in `SRS_CLARIFICATIONS.md` §E.
- 70 new tests.

### Changed
- `RolesAndPermissionsSeeder` grants officer defaults only when it creates the role; Super Admin is topped up to every permission on each run.
- After a password reset, administrators are sent to `/admin/login` (members to `/login`).

### Applied
- `eams`: backed up, then the grant migration ran (batch 4) — officer roles received the proposed defaults (19 / 7); nothing else changed.

## Phase 3 — Authentication & OTP (2026-11-29)

### Added
- OTP service with WhatsApp / Email / Fake channels: HMAC storage, single use, expiry, attempt limit (committed before errors), resend cooldown, daily caps per destination and IP, purpose and context binding.
- Account creation with mobile OTP (C-13, C-01), consent checkboxes (C-15), WhatsApp consent history.
- Member login by mobile or email (C-20), remember me, logout; per-identifier throttling and lockout; generic errors; timing equalisation.
- OTP-based forgot / reset password ending all other sessions, remember-me cookies and API tokens.
- Separate admin login and `admin` guard with mandatory OTP MFA on every login (BD-33 interim); member/admin separation middleware.
- Reusable step-up OTP service (for voting, Phase 18).
- `login_logs` for every authentication event.
- API v1 auth endpoints; `docs/API.md`; `docs/SECURITY.md`.
- Migration: `users.terms_accepted_at`, `users.password_changed_at`.
- `config/otp.php`, `OTP_*` and `EAMS_DEFAULT_COUNTRY_CODE` env keys; `ProductionGuard` rejects the fake OTP channel.
- 63 new tests.

### Changed
- Public header shows Member area / Logout for signed-in members.
- `UserFactory` mirrors a full database row (strict-mode safe).

## Phase 2 — Database Architecture (2026-11-29)

### Added
- 15 migrations creating all 38 SRS §18 tables and 29 supporting tables (see `docs/DATABASE.md`); `users` extended with mobile, role, account status (new migration — Phase 1 migrations untouched).
- Secret-ballot schema: `ballot_records` with five columns, random UUIDv4 key, no timestamps, no link to voter-side tables.
- MySQL-enforced rules: one open payment order per payable (generated column + unique), one frozen voter list per election, maker ≠ checker (`CHECK`), composite FKs for post/election/candidate/option consistency.
- 56 Eloquent models, `AppendOnly` and `HasBilingualAttributes` concerns, `BallotId` generator, enforced morph map.
- `config/rbac.php` (5 roles, 55 permissions); seeders for roles/permissions, National level + 3 SRS positions, 6 support categories, placeholder masters (BD-41), Super Admin from `SUPER_ADMIN_*` env.
- Factories for the core models; 8 new test classes (73 tests).
- `docs/DATABASE.md`.

### Changed
- `DatabaseSeeder` no longer creates a "Test User" with a hardcoded password.
- `.env.example` gains `SUPER_ADMIN_NAME/EMAIL/MOBILE/PASSWORD`.

## Phase 1 — Project Foundation (2026-11-29)

### Added
- Laravel 12 (framework 12.74) application on PHP 8.4, MySQL 8 (utf8mb4_unicode_ci, InnoDB, UTC sessions).
- Sanctum token-only API under `/api/v1` with JSON envelope and `throttle:api`.
- Storage disks: `public` (website assets only), `private` (documents, never served), `local` (scratch).
- Logging channels `app`, `payment`, `security`, `election` with redaction of passwords, OTPs, tokens and ballot selections.
- Error handling: API envelope without internals; standalone bilingual web error pages.
- Notification channel abstraction: `NotificationChannel` enum (Email, WhatsApp, Website — no SMS), `ChannelNotification` base class, `WhatsAppChannel` with provider-agnostic `WhatsAppDriver` (log + fake drivers).
- Localization: `lang/en` + `lang/hi` (including full Hindi validation messages), `SetLocale` middleware, locale switcher, per-user preference (`users.locale`).
- Bootstrap 5 + Bootstrap Icons via Vite; self-hosted Noto Sans / Noto Sans Devanagari; layouts `public`, `member`, `admin`, `pdf`.
- Status enums: `MembershipStatus` (SRS §4.3), `NominationStatus` (SRS §9.3), `ElectionStatus` (proposed), `PaymentStatus` (technical), `TicketStatus` (proposed).
- `ProductionGuard`: refuses to boot in production with debug on, non-HTTPS URL, log/array mailer, log/fake WhatsApp driver or insecure session cookies.
- `PdfRenderer` interface + DomPDF implementation; `eams:pdf-sample` command; Hindi PDF spike (C-08) — **DomPDF cannot shape Devanagari**.
- `notifications` table migration (SRS §18, Website channel).
- Local DB setup scripts; Pint config; GitHub Actions CI workflow (MySQL 8 service).
- Phase 1 automated tests (unit + feature).

### Changed
- Removed the skeleton's Tailwind CSS (SRS §21 specifies Bootstrap 5) and axios.
- `users` table gains `locale` (en / hi).

### Fixed
- Test safety: `tests/TestCase.php` now refuses to boot unless the database name ends in `_testing`, before `RefreshDatabase` can run `migrate:fresh` (protects `eams` against cached config or stray `DB_DATABASE`).
- `eams_testing` schema default collation changed from `utf8mb4_0900_ai_ci` to `utf8mb4_unicode_ci` (found by `DatabaseTest`).
- `SanctumFoundationTest` asserted the token prefix at the wrong position (Sanctum format is `{id}|{prefix}{secret}`).
- Local DB scripts could break a working manual setup: `setup-local-db.ps1` kept the quotes of a quoted `DB_PASSWORD` as part of the password and rewrote `.env` on every run, and a leftover generated SQL file would have reset `eams_app` to an old password via `ALTER USER`. Now: the setup script is a no-op when `.env` already connects, reads the password through Laravel (`scripts/lib/db-check.php`), never replaces an existing password, SQL-escapes it, and adds `ALTER USER` only with `-ResetUserPassword`/`-RotatePassword`. The runner refuses stale files (password fingerprint), shows its plan, and requires `YES` before a password change. The stale generated file was deleted. The template no longer creates an extra `eams_app@127.0.0.1` account.

## Phase 0 — Project Audit & SRS Clarification (2026-11-29)

### Added
- `docs/PROJECT_AUDIT.md`, `docs/SRS_CLARIFICATIONS.md` (C-01 … C-27, BD-01 … BD-40, S-01 … S-07, T-01 … T-11), `docs/REQUIREMENTS_TRACEABILITY.md`, `docs/DEVELOPMENT_STATUS.md`.
- Reference copies of the SRS text and roadmap under `docs/reference/`.
