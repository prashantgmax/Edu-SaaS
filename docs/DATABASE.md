# Database

Phase 2 (2026-11-29). MySQL 8, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`, UTC. Source of truth: `database/migrations/` (20 files). Verified by `tests/Feature/Database/*` against the real schema in `eams_testing`.

## 1. Conventions

| Topic | Rule |
|---|---|
| Primary keys | `BIGINT UNSIGNED AUTO_INCREMENT` — **except `ballot_records`** (random UUIDv4 `CHAR(36)`) and `role_permissions` (composite) |
| Charset | `utf8mb4_unicode_ci` on every table and text column (Hindi) — `SchemaTest` |
| Time | Stored in UTC. `TIMESTAMP` for system events; `DATETIME` for election schedule and notices; `DATE` for membership periods |
| Money | `DECIMAL(12,2)` + `currency CHAR(3)` (default `INR`). No `FLOAT`/`DOUBLE` anywhere — `SchemaTest` |
| Bilingual data | `*_en` / `*_hi` columns (T-02). System labels (roles, enums) are translation keys instead |
| Status columns | `VARCHAR`, values from PHP enums (`MembershipStatus`, `NominationStatus`, `ElectionStatus`, `PaymentStatus`, `TicketStatus`) — not MySQL `ENUM`, so the lists can change without DDL |
| Foreign keys | Default `RESTRICT` (MySQL default, no cascade). Only `role_permissions` cascades. Audit tables have **no** FKs |
| Soft deletes | Only reference / master / CMS data and `file_uploads`. **Never** on ballots, audit logs, payments, voter lists, results — `SchemaTest` |
| Polymorphic columns | Store short keys from `App\Support\MorphMap` (`member`, `nomination`, …), enforced by `Relation::enforceMorphMap` |
| Mass assignment | Only user/admin-input fields are `$fillable`. System-written models (payments, ballots, voter lists, results, audit) are fully guarded and written with `forceFill` by services |
| Profile columns | Nullable because a Draft may be incomplete; required-ness is enforced on submission (C-17) |

## 2. Tables (68)

### 2.1 SRS §18 tables (38)

| Group | Table | Purpose |
|---|---|---|
| User & Membership | `users` | Login account; `mobile` (E.164, unique), `role_id` (admin role), `account_status`, `locale` |
| | `members` | Application / profile: SRS §4.1 fields, `status`, `registration_reference`, `membership_id` |
| | `member_addresses` | Address + PIN code (fields 7–8); `location_id` → PIN row in Location Master |
| | `member_documents` | Profile photo + identity proof (fields 14–15) → `file_uploads`; review status; history kept via `is_current` |
| | `member_memberships` | Membership periods with **snapshotted** plan name and fees |
| | `membership_plans` | Plans, registration fee, renewal fee, validity (C-12) |
| | `membership_payments` | Registration / renewal fee ↔ `payment_transactions` |
| | `membership_cards` | Digital ID card; random `verification_token` for the QR URL |
| | `locations` | Location Master — **address reference only** (state → district → pin_code, C-02) |
| Administration | `roles` | The 5 SRS roles (`slug`, `is_system`, `is_admin_role`) |
| | `permissions` | Permission slugs (`group.ability`) |
| | `role_permissions` | Role ↔ permission (composite PK) |
| | `admin_assignments` | Election Officer ↔ election; Verification Officer ↔ task (`subject_type/id`); revocable |
| | `admin_activity_logs` | Append-only admin audit trail (hash chain columns) |
| | `login_logs` | Append-only login / lockout / MFA events; HMAC of attempted identifier |
| Election | `elections` | SRS §8.1 fields; National level; nomination fee; status |
| | `election_levels` | Seeded `national` only (C-03) |
| | `election_positions` | A contest: position × election, `seats`, `max_selections` (C-10), per-post fee |
| | `election_rules` | Key/JSON value per election or per post (eligibility, tie-break, ballot order …) |
| | `nominations` | The 6-field form + §9.1 snapshot + status, decision, withdrawal |
| | `nomination_documents` | Supporting documents (field 5) → `file_uploads` |
| | `nomination_payments` | Nomination fee (field 6) ↔ `payment_transactions` |
| | `candidates` | Approved nominations; `published_at` / `withdrawn_at` |
| Voter & Ballot | `voter_list_versions` | Versioned voter lists (draft → approved → published → frozen → superseded) |
| | `voter_eligibility` | Member entry in one version: eligible / excluded + reason |
| | `voting_sessions` | Step-up-verified voting session (voter side) |
| | `ballot_options` | Candidate's place on a contest's ballot (`display_order`) |
| | `ballot_records` | **Anonymous ballots** — see §6 |
| Results & Audit | `election_results` | Votes, rank, winner, tie status per candidate per contest |
| | `election_result_logs` | Append-only count / verify / approve / publish / tie log |
| | `election_audit_logs` | Append-only election audit trail |
| Other | `notifications` | Website (in-app) channel (Laravel) |
| | `notification_templates` | Event × channel × locale templates; WhatsApp template name and approval |
| | `payment_transactions` | Gateway-level ledger (see §5) |
| | `support_tickets` | Tickets with category, status, attachment |
| | `support_replies` | Reply history |
| | `website_settings` | Key/JSON settings (logo, contact, social links) |
| | `file_uploads` | Registry of every stored file (disk, random path, sniffed MIME, sha256, purpose) |

### 2.2 Supporting tables (29) — technical additions

| Table | Why it exists |
|---|---|
| `otp_verifications` | Hashed OTP challenges: purpose, channel, attempts, expiry, send count (Phase 3) |
| `password_reset_tokens`, `sessions`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks` | Laravel framework |
| `personal_access_tokens` | Sanctum API tokens |
| `master_options` | Bilingual dropdown values for gender, education qualification, profession, designation |
| `positions` | Position master (C-25): the three SRS positions, reusable across elections |
| `membership_status_history`, `nomination_status_history`, `election_status_history` | Append-only record of every status transition |
| `voter_participations` | Who voted in which contest (no ballot reference); one row per voter per contest |
| `approval_requests` | Maker-checker requests with change snapshot and staleness fingerprint |
| `payment_webhooks` | Raw gateway events; `gateway_event_id` makes processing idempotent |
| `payment_refunds` | SRS §7 refund records |
| `payment_receipts` | Receipt numbers and PDF |
| `id_sequences` | Row-locked counters for Membership ID, Registration Reference, Nomination ID, Receipt Number |
| `notification_logs` | Per-channel delivery status |
| `communication_consents` | Append-only WhatsApp opt-in / opt-out history (C-15) |
| `website_pages`, `notices`, `gallery_albums`, `gallery_images`, `leadership_profiles` | Public website CMS (SRS §15) |
| `support_ticket_categories` | The six SRS §17 categories |
| `ballot_box_seals` | Sealed digest per contest at voting close |

## 3. Relationships (summary)

```
roles ─< role_permissions >─ permissions          users >─ roles (admin role, nullable)
users ─1 members ─< member_documents >─ file_uploads
              ├─1 member_addresses >─ locations (PIN)      locations ─< locations (parent)
              ├─< member_memberships >─ membership_plans
              ├─< membership_cards / membership_status_history / membership_payments
              └─< nominations / candidates / voter_eligibility / voter_participations

election_levels ─< positions ─< election_positions >─ elections
elections ─< election_positions ─< nominations ─1 candidates ─1 ballot_options
          ├─< election_rules (optionally per post)       nominations ─< nomination_documents / nomination_payments
          ├─< voter_list_versions ─< voter_eligibility ─< voter_participations
          ├─< voting_sessions
          ├─< election_results, ballot_box_seals
          └─< admin_assignments >─ users

payment_transactions ─(payable: member | nomination)  ─1 membership_payments / nomination_payments
                     ─< payment_webhooks / payment_refunds ─1 payment_receipts

ballot_records >─ ballot_options, election_positions    (and NOTHING else — §6)
```

Composite foreign keys guarantee consistency in the database itself:

| Table | Columns → referenced | Guarantees |
|---|---|---|
| `nominations`, `candidates`, `voter_participations`, `ballot_options`, `ballot_records` | `(election_id, election_position_id)` → `election_positions(election_id, id)` | The post belongs to that election |
| `ballot_options` | `(election_position_id, candidate_id)` → `candidates(election_position_id, id)` | The candidate stands for that post |
| `ballot_records` | `(election_position_id, ballot_option_id)` → `ballot_options(election_position_id, id)` | A ballot's choice is an option of that contest |

## 4. Unique constraints and database-enforced rules

**Unique (roadmap minimum + additions):** `users.email`, `users.mobile`, `members.user_id`, `members.membership_id`, `members.registration_reference`, `nominations.nomination_id`, `nominations(election_id, election_position_id, member_id)`, `candidates(election_id, election_position_id, member_id)`, `candidates.nomination_id`, `voter_eligibility(voter_list_version_id, member_id)`, `voter_participations(election_id, election_position_id, member_id)`, `voter_participations.confirmation_reference_hash`, `payment_transactions.{reference, gateway_order_id, gateway_payment_id, idempotency_key}`, `payment_webhooks.gateway_event_id`, `payment_receipts.receipt_number`, `payment_refunds.gateway_refund_id`, `elections.code`, `election_positions(election_id, position_id)`, `ballot_options(election_position_id, candidate_id)`, `ballot_options(election_position_id, display_order)`, `ballot_box_seals.election_position_id`, `membership_cards.verification_token`, `id_sequences.sequence_key`, `file_uploads.uuid`, `master_options(type, code)`, `voter_list_versions(election_id, version_number)`, `notification_templates(event_key, channel, locale)`.

**Rules enforced by MySQL (tested in `IntegrityConstraintsTest`):**

| Rule | Mechanism |
|---|---|
| At most one open (created/pending) payment order per payable + purpose | Stored generated column `active_payable_key` (NULL when closed) + UNIQUE |
| At most one **frozen** voter list per election | Stored generated column `frozen_election_key` + UNIQUE |
| One rule value per election (or per post) per key | Generated `position_scope = COALESCE(election_position_id, 0)` + UNIQUE |
| Maker ≠ checker | `CHECK (decided_by_user_id IS NULL OR decided_by_user_id <> requested_by_user_id)` |
| One nomination / candidacy / participation per member per contest | Composite UNIQUE |
| Post ↔ election, candidate ↔ post, option ↔ post consistency | Composite foreign keys (§3) |
| Location Master: level is state / district / pin_code; a state has no parent, others always have one; PIN = 6 digits, first 1–9 | `CHECK` constraints (Phase 5, `LocationMasterTest`) |
| Location Master: a state / district name is unique within its parent (case-insensitive; deleted rows keep their key) | Stored generated column `name_key` + UNIQUE; PIN codes unique per district via `(level, parent_id, code)` |

## 5. Financial fields

| Table | Money columns | Notes |
|---|---|---|
| `membership_plans` | `registration_fee`, `renewal_fee` | No defaults; entered by administrator (BD-03); 0.00 = no payment due |
| `member_memberships` | `registration_fee`, `renewal_fee` | Snapshot at approval / renewal via `MembershipPlan::snapshot()` (also plan code, names, currency, validity) |
| `elections` / `election_positions` | `nomination_fee` | Per election, overridable per post (SRS §9.3) |
| `nominations` | `fee_amount` | Snapshot at submission |
| `payment_transactions` | `amount` | Calculated on the server, never from the client |
| `membership_payments`, `nomination_payments`, `payment_refunds`, `payment_receipts` | `amount` | Copies for reporting and receipts |

All `DECIMAL(12,2)` with a `currency` column (`EAMS_CURRENCY`, default INR, fixed per plan at creation). GST/tax lines are not modelled (BD-10). Amounts are validated and compared as strings with bcmath (`App\Support\Money`) — never floats.

## 6. Ballot separation design (SRS §11.2, §18)

```
VOTER SIDE (identity known)                  BALLOT SIDE (identity unknown)
──────────────────────────                   ──────────────────────────────
voter_list_versions                          ballot_options   (public candidate ↔ contest)
voter_eligibility  (version, member)         ballot_records   (id, election_id,
voting_sessions    (member, step-up)                           election_position_id,
voter_participations (election, post,                          ballot_option_id,
   member, has_voted, voted_at,                                integrity_hash)
   confirmation_reference_hash)              ballot_box_seals (digest per contest)

        NO shared key · NO foreign key between the sides · NO timestamps on ballots
```

`ballot_records` — enforced by `BallotSchemaTest`, `AppendOnlyTest`, `BallotIdTest`:

- **Exactly five columns.** No `user_id`, `member_id`, `voting_session_id`, `voter_eligibility_id`, IP, user agent, device id, confirmation reference, `created_at` / `updated_at`.
- **Primary key = random UUIDv4** from `random_bytes()` (`App\Support\Ballot\BallotId`), `CHAR(36)`, no auto-increment. Not `HasUuids` (UUIDv7) or `HasVersion4Uuids` (ordered), whose time ordering could correlate ballots with voting times. InnoDB clusters rows by this random key, so physical order is not insertion order.
- **Foreign keys only to ballot-side / election-structure tables** (`election_positions`, `ballot_options`), and **no table references `ballot_records`**.
- **Model:** `BallotRecord` is final, fully guarded, has no timestamps, refuses non-v4 ids, refuses update and delete, and has relationships only to `Election`, `ElectionPosition`, `BallotOption`. No identity model mentions it; it is absent from the morph map.
- Written only by `AnonymousBallotStore` inside the cast transaction (Phase 17, `VOTING_AND_BALLOT_SECRECY.md`); counting is Phase 19.

Still to do in later phases:
- Production DB grants `INSERT, SELECT` only on `ballot_records`, plus triggers blocking `UPDATE` / `DELETE`: template `database/sql/ballot_protection.sql` (Phase 17), to be applied by the DBA (Phase 37).
- MySQL general log off and binlog access restricted on the production server (Phase 37); checked by `eams:voting:secrecy-check`.
- Residual risks for the independent audit (Phase 36): documented in `VOTING_AND_BALLOT_SECRECY.md` §7.

## 7. Data lifecycle and retention

| Data | Lifecycle | Retention |
|---|---|---|
| Ballots, seals, results, result logs | Immutable after creation / publication | **Business decision BD-31** — retained indefinitely until decided |
| Audit logs, login logs, status histories, consents | Append-only | BD-31 |
| Payments, webhooks, refunds, receipts | Never deleted | BD-31 / accounting rules (BD-12) |
| Voter list versions and entries | Never deleted; amendments create new versions | BD-31 |
| Member profiles | Never deleted; status changes only | BD-31 |
| Identity documents (`file_uploads`, private disk) | Replaced documents kept (`is_current = false`) | BD-31, C-23 (Aadhaar masking) |
| OTP challenges, voting sessions | Expire; cleanup job in Phase 28 | Short (technical) |
| Master / CMS data | Soft-deleted; inactive values hidden but kept on old records | — |

No purge job exists until retention periods are confirmed.

## 8. Seed data (`php artisan db:seed`)

| Seeder | Creates |
|---|---|
| `RolesAndPermissionsSeeder` | The 5 SRS roles; 55 permission slugs in 23 groups from `config/rbac.php`; Super Admin ← all permissions (topped up on every run). Election / Verification Officer ← the proposed `default_grants`, only when the role is first created (never re-added). Member / Candidate ← none. See `RBAC.md` |
| `ElectionReferenceSeeder` | Election level `national`; positions National President, Vice President, General Secretary |
| `SupportTicketCategorySeeder` | Registration, Membership, Payment, Nomination, Voting, Other |
| `MasterOptionPlaceholderSeeder` | Placeholder dropdown values, all flagged `is_placeholder` (BD-41) |
| `SuperAdminSeeder` | First Super Admin from `SUPER_ADMIN_*` env (password ≥ 12 chars, hashed). Skipped if unset; never resets an existing password |

All seeders are idempotent: they create missing rows only and never overwrite administrator edits (`SeederTest`). No demo users, no hardcoded passwords.

Not seeded on purpose (business decisions): membership plans and fees (BD-03), locations (data source BD-44).

### Membership application (Phase 6 — no schema change)

- `members` holds one application per account (Draft → Submitted); `registration_reference` is set on submission (`REG-` + 10 random characters, BD-04 interim).
- `member_addresses` (type `primary`) holds Address and PIN code; `location_id` is set only when the PIN maps to exactly one Location Master entry (C-02).
- `member_documents` keeps every uploaded photo / identity proof; `is_current` marks the one in use, replaced ones stay as history.
- `file_uploads`: private disk, path `{purpose}/{YYYY}/{MM}/{uuid}.{ext}`, sniffed `mime_type`, `sha256` of the stored bytes, `metadata` (image size, `reencoded`).
- `membership_status_history` gets a row when the Draft is created (`from_status` NULL) and on every transition.

### Results (Phase 19 — no schema change)

- `election_results`: one row per candidate on the ballot, written by the count. `rank` 1, 2, 2, 4 …; `tie_status` NULL, `pending_authorized_decision` or `resolved`; `count_digest` = SHA-256 over `count-v1|election`, one line per sealed box (`box|contest|count|seal digest`) and per candidate (`votes|contest|option|candidate|votes`); `published_at` set by the publication.
- `election_result_logs.action`: `count_run`, `verification` (`details.reproduced`), `tie_resolution` (`details.winners`, `rule`, `reason`), `approval`, `publication`. `result_digest`: the count digest for count and verification, the result digest (numbers, ranks, winners, decisions) otherwise.
- `admin_activity_logs.action = results.published_notified` marks that Result Published was sent.
- Status: Voting Closed → Counting (count) → Result Pending Approval (verified, nothing left to decide) → Result Published (approved publication).

### Online voting (Phase 18 — no schema change)

- `voting_sessions.updated_at` is the last use (idle time).
- `voter_participations.confirmation_reference_hash`: the reference is `VOTE-` + 16 characters from HMAC(submission key, member, contest); the submission key exists only in the form.
- `notifications.data`: `{"event": "voting_started" | "vote_recorded", "election_id": n}`.
- `admin_activity_logs.action = voting.started_notified` marks that Voting Started was sent.

### Voting (Phase 17 — no schema change)

- `voter_participations`: created and marked as voted inside the cast transaction; `has_voted` goes from 0 to 1 once; `confirmation_reference_hash` is a keyed hash (domain `vote-confirmation`).
- `voting_sessions`: `session_token_hash` is a keyed hash (domain `voting-session`); `expires_at` never after the voting end; a new session sets `ended_at` of the earlier ones. `otp_verifications.context.voting_session_opened` marks a used step-up code.
- `ballot_records.integrity_hash`: HMAC-SHA-256 over `ballot-v1|id|election|contest|option` with `VOTING_INTEGRITY_KEY`.
- `ballot_box_seals`: one row per contest, written when voting closes; `algorithm = sha256/ballot-box-v1`; `sealed_by_user_id` stays NULL (closed by the schedule); only `verified_at` may change.
- Lock order while casting: `elections` (shared) → `voter_list_versions` (shared) → `voter_eligibility` → `voting_sessions` → `voter_participations`. Closing locks `elections` exclusively.

### Voter lists (Phase 16 — no schema change)

- `voter_list_versions`: `version_number` counts per election; `rules_snapshot` holds the five rule values; `content_hash`, `eligible_count`, `excluded_count` are written once; `parent_version_id` and `reason` only for amendments, which pass all steps at once.
- `voter_eligibility`: one row per member who has ever been approved (`membership_id` not NULL); `exclusion_reason` is a code of `VoterEligibilityCheck::REASONS`.
- `election_rules`: new keys `voter_validity_required`, `voter_fee_check`.
- `file_uploads.purpose = voter_list_export`, `metadata.voter_list_version_id`.

### Scrutiny and candidates (Phase 15 — no schema change)

- `nominations`: `decided_at`, `decided_by_user_id`, `rejection_reason`, `withdrawn_at`, `withdrawal_reason` are set by the matching step.
- Document checks are entries `nomination.documents_checked` of the audit trail (`new_value.in_order`); the latest one counts.
- `candidates`: created when a nomination is approved (`status` approved), `withdrawn` with the nomination, `published_at` when the final list is published.
- `ballot_options`: created once, when the final list is published; `display_order` starts at 1 in every post.

### Nominations (Phase 14 — no schema change)

- `nominations.nomination_id`: `NOM-` + 10 random characters, NULL until Submitted (not taken from `id_sequences`); `submitted_at` is set at the same moment.
- `nominations.manifesto` holds sanitized HTML; `snapshot_*` columns are frozen at submission; `fee_amount` is the frozen fee (0.00 = none).
- `nomination_payments` gets a row only for the payment that submitted the nomination.
- `nomination_status_history`: one row per status, the first with `from_status` NULL.
- Rejected and withdrawn nominations keep their row, so the same post cannot be applied for again in that election (unique key).

### Elections (Phase 13 — no schema change)

- `elections.status` follows `ElectionStatus` one step at a time; `published_at` is set by publication. `nomination_fee`: NULL = not decided, 0.00 = no fee (Phase 14).
- `election_rules.rule_key`: the keys of `App\Support\Elections\ElectionRules::CATALOG`; no row = not decided. Dates in rules are ISO 8601 UTC text; texts are `{"en": …, "hi": …}`.
- `election_status_history.metadata`: `scheduled_at` for time-driven steps, `approval_request_id` for approved ones.

### Two-person approval (Phase 12 — no schema change)

- `approval_requests.payload` = `{"before": …, "proposed": …}`; `subject_fingerprint` = SHA-256 of the canonical `before` state. Statuses: pending → approved → executed, or rejected / expired / stale (final). One pending request per action and record (enforced under a lock on the record).

### Membership management (Phase 10 — no schema change)

- Renewal adds a `member_memberships` row (`period_type` = `renewal`, plan snapshot, `renewal_fee` = amount charged); the old row becomes `superseded`. The renewal payment's payable is the old period (`member_membership`); `membership_payments` links it to the new one.
- The expiry job sets the period and the member to `expired` (off until BD-05).
- `file_uploads.purpose`: `member_export`, `member_import`, `member_import_confirmed` — temporary, private, removed by `eams:member-files:prune`.
- Imported members start with one `membership_status_history` row (NULL → `pending_verification`, `metadata.import_sha256`).

### Membership cards (Phase 9 — no schema change)

- `membership_cards`: one `active` card per member (older ones `superseded`, or `revoked` with a reason); `verification_token` = 64 hex characters; `valid_until` copied from the membership period. Card images and PDFs are rendered on demand from current data (`file_upload_id` stays NULL).

### Verification and approval (Phase 8 — no schema change)

- `member_documents.review_status`: pending / verified / not_accepted, with reviewer, time and note.
- Approval writes `members.membership_id` (`MEM-000001`, counter `membership_id`), one `member_memberships` row (`initial`, plan snapshot, registration fee actually charged) and links the `membership_payments` row to it.
- `id_sequences` is incremented with one atomic upsert (no read-then-insert, which deadlocked on a new key).

### Payments (Phase 7 — no schema change)

- `payment_transactions`: one row per gateway order. `reference` = `PAY-` + 16 random characters (used in member URLs); `payable` = the application (`member`) for the registration fee; `amount` from the plan, never from the client; statuses created → pending → paid / failed / expired, then refunded / partially_refunded. `metadata` (hidden) keeps review flags (`review_required`, `flags[]`: late_capture, duplicate_capture, amount_mismatch, …).
- `payment_webhooks`: every signed event (unique `gateway_event_id`); rejected signatures are stored without their body.
- `payment_receipts`: one per paid transaction, `receipt_number` from `id_sequences` key `payment_receipt`; the PDF is rendered from the row on demand (`file_upload_id` stays NULL).
- `membership_payments`: links a paid registration fee to the application.
- `payment_refunds`: refund records entered by administrators (`status` = `recorded`).

### Location Master import (Phase 5)

UTF-8 CSV, header row required, one row per PIN code, columns in any order: `state_en` (required), `state_hi`, `district_en` (required), `district_hi`, `pin_code` (required, 6 digits, first 1–9). Admin screen *Location Master → Import* (up to `eams.location_import.max_rows_web` rows) or, for any size:

    php artisan eams:import-locations path/to/file.csv [--dry-run]

All-or-nothing: any invalid row rejects the file with line numbers. Matching is case-insensitive; existing places keep their names and active status, empty Hindi names are filled in, deleted places are restored; re-importing the same file changes nothing. Each import writes one `locations.imported` audit entry with the counts.

## 9. Migrations

| File | Tables |
|---|---|
| `0001_01_01_000000…000002`, `2026_11_29_085256`, `2026_11_29_091458` | Phase 1: users, sessions, password reset, cache, jobs, Sanctum tokens, notifications |
| `2026_11_29_200100_create_rbac_tables` | roles, permissions, role_permissions |
| `2026_11_29_200200_add_identity_columns_to_users_table` | users + mobile, mobile_verified_at, role_id, account_status, last_login_at, deactivated_at |
| `2026_11_29_200300_create_reference_data_tables` | master_options, locations, membership_plans, election_levels, positions, support_ticket_categories, id_sequences |
| `2026_11_29_200400_create_file_uploads_table` | file_uploads |
| `2026_11_29_200500_create_member_tables` | members, member_addresses, member_documents, member_memberships, membership_status_history, membership_cards |
| `2026_11_29_200600_create_payment_tables` | payment_transactions, membership_payments, payment_webhooks, payment_refunds, payment_receipts |
| `2026_11_29_200700_create_election_tables` | elections, election_positions, election_rules, election_status_history, admin_assignments |
| `2026_11_29_200800_create_nomination_tables` | nominations, nomination_documents, nomination_status_history, nomination_payments, candidates |
| `2026_11_29_200900_create_voter_tables` | voter_list_versions, voter_eligibility, voting_sessions, voter_participations |
| `2026_11_29_201000_create_ballot_tables` | ballot_options, ballot_records, ballot_box_seals |
| `2026_11_29_201100_create_result_and_audit_tables` | election_results, election_result_logs, election_audit_logs, admin_activity_logs, login_logs |
| `2026_11_29_201200_create_communication_tables` | otp_verifications, notification_templates, notification_logs, communication_consents |
| `2026_11_29_201300_create_support_tables` | support_tickets, support_replies |
| `2026_11_29_201400_create_website_tables` | website_settings, website_pages, notices, gallery_albums, gallery_images, leadership_profiles |
| `2026_11_29_201500_create_approval_requests_table` | approval_requests (+ CHECK maker ≠ checker) |
| `2026_11_29_210100_add_auth_columns_to_users_table` | Phase 3: users + terms_accepted_at, password_changed_at |
| `2026_11_29_220100_apply_proposed_default_role_grants` | Phase 4 data only: proposed officer grants for empty roles |
| `2026_11_29_230100_add_integrity_rules_to_locations_table` | Phase 5: locations `name_key` + UNIQUE, CHECK level / parent / PIN format |

Rules:
- Migrations already applied to `eams` are never edited; changes go into new migrations. That is why `users` is altered by a separate Phase 2 migration.
- `MigrationRollbackTest` proves that a full reset and re-migrate works, and that a Phase 2-only rollback restores the Phase 1 `users` table.
- Production blocks destructive commands (`migrate:fresh`, `db:wipe`, `migrate:reset`).
