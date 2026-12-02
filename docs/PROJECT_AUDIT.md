# Project Audit — Phase 0

| Item | Value |
|---|---|
| Project | Education Association Membership & Election Management System (EAMS) |
| Audit date | 2026-11-29 |
| Inputs | SRS v1.0 ([extracted text](reference/SRS_v1.0_extracted.txt)), Phase-wise roadmap ([copy](reference/ROADMAP.txt)) |
| Working directory | `C:\Users\Acer\OneDrive\Desktop\Education Association Membership Election` |
| Result | **Greenfield project** — the directory was empty before Phase 0 |
| Related | [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md) · [REQUIREMENTS_TRACEABILITY.md](REQUIREMENTS_TRACEABILITY.md) · [DEVELOPMENT_STATUS.md](DEVELOPMENT_STATUS.md) |

---

## 1. Summary

- The project directory contained no files: no Laravel application, no database, no frontend, no tests. This is a **greenfield** build.
- The SRS (v1.0) is marked "Initial specification for review and development planning" and its §27 sign-off table is blank. Development proceeds on documented interim interpretations; 27 clarifications (C-01 … C-27), 7 sign-off items (S-01 … S-07) and 40 undefined business rules (BD-01 … BD-40) are tracked in [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md).
- The development machine is missing **PHP, Composer and Git**. MySQL 8.0.41 and Node.js 20 are installed. Phase 1 cannot start until PHP 8.2+ and Composer are installed (see §3).
- The highest-impact risks are ballot-secrecy leakage, the Laravel 12 support window ending on 24 Feb 2027, Hindi rendering in DomPDF, and WhatsApp Business API onboarding time (see §7).

---

## 2. Inspection checklist (roadmap Phase 0 tasks)

| Check | Result |
|---|---|
| Complete project directory | Empty → greenfield |
| Laravel version (must be 12.x) | Not present — will be installed in Phase 1 |
| PHP version (8.2+) | **PHP not installed** on this machine |
| `composer.json` | Not present |
| `package.json` | Not present |
| `.env.example` | Not present |
| Database configuration (utf8mb4) | Not present; MySQL 8.0.41 server is running (service `MySQL80`) |
| Migrations / models / controllers / services | Not present |
| Middleware / policies | Not present |
| `routes/web.php`, `routes/api.php` | Not present |
| Authentication | Not present |
| Frontend (Bootstrap 5 / Vite) | Not present |
| Localization (`lang/en`, `lang/hi`) | Not present |
| Admin panel | Not present |
| Existing tests | Not present |
| Full SRS read; traceability matrix | Done → [REQUIREMENTS_TRACEABILITY.md](REQUIREMENTS_TRACEABILITY.md) |
| SRS ambiguities / contradictions | Done → C-01 … C-27 |
| Referenced but undefined business rules | Done → BD-01 … BD-40 |

---

## 3. Development environment audit

| Tool | Required by | Found | Notes |
|---|---|---|---|
| OS | — | Windows 10 Home 10.0.19045 | Production target is Linux VPS (SRS §21); dev on Windows is fine |
| PHP | Laravel 12 needs PHP 8.2–8.4 | **Not installed** | **Blocker for Phase 1.** Recommend PHP 8.4 (security support to end of 2028) with extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `zip`, `curl`, `sodium`, `bcmath` |
| Composer | Laravel install & packages | **Not installed** | **Blocker for Phase 1.** Composer 2.x |
| Git | SRS §21 (Git) | **Not installed** | Needed for version control and Git-based deployment (Phase 37) |
| MySQL | SRS §21 | MySQL Server 8.0.41, service `MySQL80` running | Needs a dedicated app schema + least-privilege user (no root in `.env`) |
| Node.js / npm | Vite + Bootstrap 5 build | Node 20.15.0 / npm 10.7.0 | OK for Vite 6 |
| Python | — | 3.12.4 | Not used by the app |
| winget | Installing PHP/Composer/Git | Available | User is not an administrator; user-scope installs preferred |
| Other | — | SQL Server Express (running) | Not used by this project |

### Working-copy location risk
The project lives under **OneDrive** (`…\OneDrive\Desktop\…`). OneDrive will try to sync `vendor/` and `node_modules/` (tens of thousands of files) and — more importantly — `storage/app/private`, which will hold identity proofs and other PII during testing. Recommendation **T-10**: move the working copy to a non-synced folder (e.g. `C:\dev\eams`) before Phase 1, or exclude those folders from sync.

---

## 4. Current state

| Area | State |
|---|---|
| Current architecture | None (greenfield) |
| Existing modules | None |
| Existing database | None (MySQL server available, no schema) |
| Existing APIs | None |
| Existing UI | None |
| Existing authentication | None |
| Conflicting modules | None in code. Stack conflict noted: the reference MLM roadmap used Tailwind CSS, Redis and Cloudflare; the SRS specifies **Bootstrap 5** and does not mandate Redis or a CDN. **The SRS is followed.** |

---

## 5. Missing modules

Everything is missing. Modules to build, in roadmap order:

| Phase | Module | SRS |
|---|---|---|
| 1 | Laravel 12 foundation, bilingual layouts, storage disks, logging, notification channel abstraction | §19, §21 |
| 2 | Database architecture (all §18 tables + supporting tables, ballot separation) | §18 |
| 3 | Authentication, OTP, admin MFA, step-up OTP service | §4.1, §20 |
| 4 | RBAC (5 roles), admin assignments, audit-log foundation | §3, §20 |
| 5 | Master data, Location Master, Membership Plans | §2.1, §4.1, §7 |
| 6 | Member registration (15 fields, Draft, documents) | §4 |
| 7 | Payment system (Razorpay), receipts, refunds, reconciliation | §7 |
| 8 | Membership verification & approval, Membership ID | §4.2, §5 |
| 9 | Digital ID card & QR verification | §5.1 |
| 10 | Membership management (search, suspend, renewal, import/export) | §5 |
| 11 | Member dashboard | §6 |
| 12 | Maker-checker framework | §14 |
| 13 | Election management | §8 |
| 14 | Candidate nomination (6 fields) | §9 |
| 15 | Scrutiny, withdrawal, final candidate list | §9.2, §9.3 |
| 16 | Voter management (list, versions, freeze) | §10 |
| 17 | Ballot secrecy architecture | §11.2, §18 |
| 18 | Online voting | §11 |
| 19 | Counting & results | §12 |
| 20 | Notifications (WhatsApp, Email, Website) | §13 |
| 21 | Public website & CMS | §15 |
| 22 | Support & helpdesk | §17 |
| 23 | Admin dashboard & election monitoring | §14 |
| 24 | Reports & analytics | §16 |
| 25 | REST API v1 consolidation | §2.1, §24 |
| 26 | Tamper-evident audit logging | §11.2, §19 |
| 27–39 | Hardening, queues, frontend completion, testing, UAT, DR, audit readiness, deployment, QA, handover | §19, §20, §23, §25, §26 |

---

## 6. SRS conflicts found (summary)

Full text, proposals and owners: [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md).

| ID | Topic | Proposed interpretation (awaiting confirmation) |
|---|---|---|
| C-01 | OTP channel (SMS excluded) | WhatsApp authentication template; Email fallback |
| C-02 | National-only vs location/area references | Location Master = address reference only; scope fixed to National |
| C-03 | Election type/levels truncated | National only |
| C-04 | "WhatsApp / WhatsApp" duplicates | WhatsApp, Email, Website; per-event matrix to confirm |
| C-05 | Search vs filtering | One search box + status filter only |
| C-06 | Who verifies nominations | Permission-based, assignment-scoped |
| C-07 | Candidate role | Derived capability of a Member |
| C-08 | Hindi in DomPDF | Spike in Phase 1; mPDF fallback with approval |
| C-09 | Timeline gaps | Re-estimate after sign-off |
| C-10 | Seats/selections/abstain/NOTA | max_selections = 1 default; no NOTA |
| C-11 | Ballot submission unit | One record per contest; one page UI |
| C-12 | Validity/renewal/expiry | Plan validity; expiry job disabled until confirmed |
| C-13 | Draft needs an account | Account + OTP first, then Draft application |
| C-14 | Vote confirmation reference | Proves participation only; voter side only |
| C-15 | Consent | Checkboxes, not profile fields |
| C-16 | Membership rejection reason | Required (configurable) |
| C-17 | Mandatory fields | All 15 required (configurable) |
| C-18 | Email verification | Only if Email OTP fallback approved |
| C-19 | "Fee status" for voting | Per-election rule |
| C-20 | Login identifier | Mobile or email + password |
| C-21 | Membership approval authority | Permission-based; maker-checker optional |
| C-22 | Officer + member on one account | Separate accounts |
| C-23 | Identity proof / Aadhaar | Upload only, masked Aadhaar advised, private storage |
| C-24 | Experience unit, Designation input | Years; dropdown + "Other" text |
| C-25 | Position list | Master seeded with 3 SRS positions |
| C-26 | Timezone | UTC storage, Asia/Kolkata display |
| C-27 | Laravel 12 support ends 24 Feb 2027 | Build on 12; request upgrade approval before go-live |

---

## 7. Technical risks

Likelihood/Impact: H = high, M = medium, L = low.

| ID | Risk | L | I | Mitigation | Phase |
|---|---|---|---|---|---|
| R-01 | **Ballot secrecy leakage** via auto-increment IDs, time-ordered UUIDs, timestamps, application logs, MySQL general/binary logs, queue payloads, error trackers and backups. Laravel 12 `HasUuids` generates time-ordered **UUIDv7**; `HasVersion4Uuids` generates **ordered** (timestamp-prefixed) UUIDs — **neither may be used for ballot IDs.** | M | H | Random UUIDv4 from a CSPRNG (`random_bytes`) generated by a dedicated generator class; no timestamps on `ballot_records`; no FK/relationship to identity tables; casting synchronous (never queued); log redaction; general log off; binlog access restricted; encrypted, restricted backups; schema tests. Residual risk (privileged DB operator correlating binlog order) documented for the independent audit. | 2, 17, 18, 27, 35, 36 |
| R-02 | Double voting through races (double-click, parallel requests, two devices) | M | H | One DB transaction; `SELECT … FOR UPDATE` on the participation row; unique `(election_id, position_id, member_id)`; idempotency key; concurrency tests on real MySQL | 17, 18, 32 |
| R-03 | **Laravel 12 security support ends 24 Feb 2027** (bug fixes ended 13 Aug 2026) | H | M | Build on 12 per SRS; avoid deprecated APIs; request approval to upgrade before go-live (C-27) | 1, 37 |
| R-04 | **Hindi PDF rendering** — DomPDF has no complex-script shaping | H | M | Spike in Phase 1; `PdfRenderer` abstraction; mPDF/Chromium fallback with approval (C-08) | 1, 9, 19 |
| R-05 | WhatsApp Business API onboarding (business verification, template approval) delays OTP and notifications | H | H | Provider-agnostic driver; Email OTP fallback; start onboarding early; templates drafted in Phase 20 | 3, 20 |
| R-06 | Server clock drift affecting nomination/voting windows | L | H | NTP on servers; windows checked against DB/server time at **commit**; never only by the scheduler | 13, 18, 28, 37 |
| R-07 | Traffic spike at voting window open | M | H | Stateless app tier; indexed participation lookups; no heavy work on cast path; load test (Phase 33); capacity figure = BD-38 | 18, 33 |
| R-08 | Stored XSS through rich-text manifesto (and notices, ticket replies, names) | M | H | Server-side allow-list sanitizer (T-06); Blade escaping; CSP | 14, 21, 22, 27 |
| R-09 | CSV/Excel formula injection in exports | M | M | Prefix cells starting with `= + - @ \t \r` | 10, 16, 24 |
| R-10 | PII exposure: identity proofs, mobile numbers, voter lists | M | H | Private disk; authorized streaming; IDOR policies; export permission + audit; masked display of mobile numbers in lists | 6, 8, 10, 16, 24 |
| R-11 | Aadhaar images uploaded as identity proof; Aadhaar Authentication API is out of scope (§2.2) | M | H | Upload only; advise masked Aadhaar; restricted access; retention rule from Org Rep (C-23, BD-31) | 6, 35 |
| R-12 | Payment marked paid from client response; amount tampering; webhook replay | M | H | Server-side amount; signature + webhook verification; idempotency on gateway event ID; unique gateway IDs; reconciliation job | 7, 32 |
| R-13 | Concurrent ID generation producing duplicate Membership IDs / receipt numbers | M | M | `id_sequences` row lock inside the approval transaction; unique constraints | 2, 7, 8, 32 |
| R-14 | SRS not signed off; rules may change late | H | M | Every undefined rule configurable; decisions tracked; change log | all |
| R-15 | Working copy inside OneDrive syncs PII test files and `vendor/` | M | M | T-10: move project out of OneDrive or exclude folders | 1 |
| R-16 | Dev toolchain missing (PHP, Composer, Git) | H | M | Install before Phase 1 (§3) | 1 |
| R-17 | Insider tampering with frozen voter list or published results | L | H | Immutable versions; maker-checker; hash-chained audit logs; `audit:verify` | 12, 16, 19, 26 |
| R-18 | Single-region VPS outage during voting window | L | H | Daily + election-period backups; tested restore; runbook; window-extension rule (BD-29) | 35, 37 |

---

## 8. Recommended architecture

### 8.1 Logical view

```
                 Browser (Bootstrap 5, Hindi/English)        Future Android app
                          │  session + CSRF                        │  Sanctum token
                          ▼                                        ▼
   ┌──────────────── routes/web.php ────────────────┐   ┌── routes/api.php (/api/v1) ──┐
   │ Public · Member · Admin (/admin, MFA enforced) │   │ JSON envelope, Accept-Language│
   └───────────────┬────────────────────────────────┘   └──────────────┬───────────────┘
                   ▼                                                    ▼
          Middleware: locale, auth, MFA, throttle, security headers, no-store (ballot)
                   ▼                                                    ▼
          Form Requests (validation, shared by web + API)  ──  Policies (RBAC + assignment)
                   ▼
          Actions / Services  (all business rules live here — never in Blade or JS)
           ├─ Membership, Registration, Verification, Cards
           ├─ Payments (PaymentGatewayInterface → RazorpayGateway)
           ├─ Elections, Nominations, Scrutiny, VoterList
           ├─ Voting  ── VOTER SIDE ──────────────┐   ┌── BALLOT SIDE ───────────────
           │   VoterEligibilityService            │   │ AnonymousBallotStore
           │   VotingSessionService               │   │ BallotBoxSealService
           │   ParticipationLedger                │   │ (no identity in, no identity out)
           │   BallotCastService ── one DB transaction ──┘
           ├─ Results (count, tie, verify, approve, publish)
           ├─ ApprovalRequests (maker-checker)
           ├─ Notifications (Email / WhatsApp / Website channels, queued)
           └─ AuditLogger (append-only, hash chain)
                   ▼
          Eloquent models  ─────────►  MySQL 8 (utf8mb4_unicode_ci, InnoDB)
                   │
          Queue (database driver) + Supervisor · Scheduler (cron) · Private storage disk
```

### 8.2 Principles

1. **Thin controllers.** Controllers authorize, call one Action/Service, and return a view or an API Resource.
2. **One rule, one place.** Web and API share Form Requests, Policies and Services, so behaviour cannot drift.
3. **Enums for every status** (`MembershipStatus`, `NominationStatus`, `ElectionStatus`, `PaymentStatus`, `TicketStatus`); transitions validated in services and recorded in `*_status_history`.
4. **Configuration over invention.** Every undefined rule (BD-xx) is a setting or per-election rule — never a hardcoded value.
5. **Ballot isolation.** Ballot-side classes accept only `(election_id, position_id, ballot_option_id)` and never receive a member, user, session or request object.
6. **Money** is `DECIMAL(12,2)`, calculated on the server from configuration, and snapshotted on every membership, nomination and payment.
7. **Time.** Stored in UTC; displayed in Asia/Kolkata (C-26); windows enforced at commit time against server time.
8. **Logging without secrets.** OTPs, passwords, tokens and ballot selections are never logged; a log processor redacts known sensitive keys.
9. **Every critical action is audited** through one `AuditLogger` service (hash chain added in Phase 26).
10. **Admin panel is web-only.** The API covers public, member, nomination and voting features (roadmap Phase 25); no admin API without approval.

### 8.3 Directory structure (Phase 1)

```
app/
  Http/Controllers/{Public,Member,Admin,Api/V1}/
  Http/{Requests,Resources,Middleware}/
  Models/  Enums/  Services/  Actions/  Jobs/  Events/  Listeners/
  Notifications/  Policies/  Exceptions/  Support/
lang/{en,hi}/
resources/views/{public,member,admin,pdf,components}/
docs/
```

---

## 9. Key technical decisions

These are proposals awaiting Project Owner approval (tracked as T-01 … T-11 in [SRS_CLARIFICATIONS.md](SRS_CLARIFICATIONS.md#section-d--technical-decisions-needing-approval)).

| ID | Decision | Recommendation | Reason |
|---|---|---|---|
| T-01 | RBAC | **Custom** implementation on the SRS table names `roles`, `permissions`, `role_permissions`; admin role on `users.role_id`; `admin_assignments` for election/task scoping | Matches §18 exactly; spatie/laravel-permission would add `model_has_roles`/`model_has_permissions` tables the SRS doesn't list. No `Gate::before` super-admin bypass — Super Admin gets explicit permissions, so maker-checker (maker ≠ checker) and ballot rules still apply to them. |
| T-02 | Bilingual data | `name_en` / `name_hi` (and `content_en` / `content_hi`) columns | Only two languages; indexable and searchable; simpler validation than JSON |
| T-03 | Queue / cache / session | `database` driver for each; Supervisor for workers; cron for scheduler | SRS does not mandate Redis; fewer moving parts; Redis can be enabled by config later |
| T-04 | Payment integration | Laravel HTTP client + own HMAC-SHA256 signature checks behind `PaymentGatewayInterface` | Fully testable with `Http::fake()`; no SDK lock-in; allows "other approved provider" (§7) |
| T-05 | QR code | `endroid/qr-code` | Maintained, PHP 8.2+, SVG output |
| T-06 | HTML sanitizer | `symfony/html-sanitizer` with explicit allow-list | Modern, allow-list-first, maintained by Symfony |
| T-07 | PDF | `barryvdh/laravel-dompdf` per SRS; `PdfRenderer` interface | Keeps SRS stack; lets us swap only if C-08 spike fails |
| T-08 | Test DB | MySQL 8 test schema (e.g. `eams_testing`) | Row locks, unique-constraint races and utf8mb4 behave differently on SQLite |
| T-09 | Fonts | Self-hosted Noto Sans + Noto Sans Devanagari via npm `@fontsource` | No third-party CDN tracking; consistent Hindi rendering |
| T-10 | Working copy | Move out of OneDrive | See §3 |
| T-11 | Framework at go-live | See C-27 | Support window |

Other libraries planned (all on the SRS stack): `laravel/sanctum` (auth), `maatwebsite/excel` (Excel/CSV), `pragmarx/google2fa` (only if TOTP is approved for admin MFA, BD-33), Bootstrap 5 + Bootstrap Icons via Vite, a rich-text editor for the manifesto (Quill, self-hosted) in Phase 14.

---

## 10. Database plan (summary)

Detailed design is Phase 2 → `docs/DATABASE.md`.

**Conventions**
- InnoDB, `utf8mb4` / `utf8mb4_unicode_ci` everywhere (Hindi).
- `BIGINT UNSIGNED` auto-increment PKs for ordinary tables; **ballot tables are the exception** (random UUIDv4, no timestamps).
- Public-facing references (Registration Reference, QR token, Nomination ID, vote confirmation reference) are non-guessable.
- Money: `DECIMAL(12,2)`; currency column; amounts snapshotted.
- Bilingual: `*_en` / `*_hi`.
- Soft deletes only on reference/master and CMS data. **Never deleted:** ballots, audit logs, payments, voter-list versions, election results.

**Table groups**

| Group | Tables |
|---|---|
| SRS — User & Membership | users, members, member_documents, member_addresses, member_memberships, membership_plans, membership_payments, membership_cards, locations |
| SRS — Administration | roles, permissions, role_permissions, admin_assignments, admin_activity_logs, login_logs |
| SRS — Election | elections, election_levels, election_positions, election_rules, nominations, nomination_documents, nomination_payments, candidates |
| SRS — Voter & Ballot | voter_eligibility, voter_list_versions, voting_sessions, ballot_records, ballot_options |
| SRS — Results & Audit | election_results, election_result_logs, election_audit_logs |
| SRS — Other | notifications, notification_templates, payment_transactions, support_tickets, support_replies, website_settings, file_uploads |
| Supporting (technical) | otp_verifications, password_reset_tokens, sessions, jobs, job_batches, failed_jobs, cache, cache_locks, personal_access_tokens, master_options, membership_status_history, nomination_status_history, election_status_history, voter_participations, approval_requests, payment_webhooks, payment_refunds, payment_receipts, id_sequences, notification_logs, communication_consents, website_pages, notices, gallery_albums, gallery_images, leadership_profiles, support_ticket_categories, ballot_box_seals |

**Payment tables:** `payment_transactions` is the gateway-level ledger (one row per gateway order); `membership_payments` and `nomination_payments` link a domain payable to its transaction; `payment_receipts`, `payment_refunds` and `payment_webhooks` hang off the transaction.

**Ballot separation (SRS §11.2, §18)**

```
VOTER SIDE (identity known)             BALLOT SIDE (identity unknown)
voter_list_versions                     ballot_options  (election, position, candidate, order)
voter_eligibility (version, member)     ballot_records  (id UUIDv4, election_id, position_id,
voting_sessions   (member, step-up)                      ballot_option_id, integrity_hash)
voter_participations                    ballot_box_seals (digest per contest at close)
  (election, position, member, voted,
   hashed confirmation ref)
            ── NO shared key · NO foreign key · NO timestamps on ballots ──
```

`ballot_records` has **no** `user_id`, `member_id`, `voting_session_id`, `voter_eligibility_id`, IP, user agent, device, confirmation reference or timestamps, no Eloquent relationship to identity tables, and the production DB user gets `INSERT, SELECT` only on it.

---

## 11. Development sequence

Phases run strictly in order; each one finishes with tests, docs and a status update before the next begins.

| Order | Phases | SRS §22 module (days) |
|---|---|---|
| 1 | 0 Audit · 1 Foundation · 2 Database | UI/UX & Database Design (4) |
| 2 | 3 Auth & OTP · 6 Registration | Authentication & Registration (5) |
| 3 | 4 RBAC & audit foundation · 5 Masters, Location, Plans · 12 Maker-checker | Central Admin & Location Master (5) |
| 4 | 7 Payments · 20 Notifications | Payment & Notifications (3) |
| 5 | 8 Verification · 9 ID card & QR · 10 Membership mgmt · 11 Member dashboard | Membership Management (5) |
| 6 | 13 Elections | Election Management (5) |
| 7 | 14 Nomination · 15 Scrutiny & final list | Nomination Management (4) |
| 8 | 16 Voter management | Voter Management (3) |
| 9 | 17 Ballot secrecy · 18 Online voting | Online Voting (6) |
| 10 | 19 Results · 23 Admin dashboard · 24 Reports | Results & Reports (3) |
| 11 | 21 Website · 22 Helpdesk · 25 API · 26 Audit chain · 27 Hardening · 28 Queue/Scheduler · 29 Frontend | Not separately estimated (C-09) |
| 12 | 30–33 Testing · 34 Mock election/UAT · 35 DR · 36 Audit readiness · 37 Deployment · 38 QA · 39 Handover | Testing & Deployment (5) + not estimated |

Note: the roadmap's numeric order (Phase 4 before 6, Phase 7 before 8) is followed because later phases depend on earlier ones (registration needs masters and plans; approval needs payments). The table above only shows how the work maps onto the SRS §22 budget.

---

## 12. Prerequisites to start Phase 1

| # | Prerequisite | Who |
|---|---|---|
| 1 | Install PHP 8.4 (or 8.3) with the extensions in §3 | Developer machine (needs approval to download) |
| 2 | Install Composer 2 | Developer machine (needs approval to download) |
| 3 | Install Git | Developer machine (needs approval to download) |
| 4 | Create MySQL schemas `eams` and `eams_testing` and a dedicated app user (not root) | Machine owner runs the SQL; the app password goes only into `.env` |
| 5 | Decide on T-10 (move working copy out of OneDrive) | Project Owner |
