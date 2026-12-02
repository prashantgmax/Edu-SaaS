# Security

Started in Phase 3 (2026-11-29) with authentication and OTP; completed in Phase 27 (hardening), Phase 26 (tamper-evident audit) and Phase 36 (independent audit readiness). All values below are **technical defaults** — configurable, and listed here so they can be reviewed.

## 1. Accounts

| Rule | Implementation |
|---|---|
| Account creation (C-13) | Name, mobile, email, password → mobile OTP → account created. Nothing is written to `users` before the OTP is verified; the pending details (password already **hashed**) live in the OTP challenge, which is never serialized |
| Separate admin and member accounts (C-22) | Admin accounts (with an admin role) can sign in **only** at `/admin/login`; member accounts **only** at `/login`. The `account:member` / `account:admin` middleware re-checks on every request and ends sessions that no longer qualify (deactivated, role removed) |
| Duplicate protection | `UNIQUE(users.email)`, `UNIQUE(users.mobile)` + validation; re-checked inside the account-creation transaction (race-safe) |
| Inactive accounts | `account_status = inactive` cannot sign in (same generic error) and is signed out on the next request |

## 2. One-time passwords (`App\Services\Otp\OtpService`, `config/otp.php`)

| Rule (roadmap Phase 3) | Default | Notes |
|---|---|---|
| Length | 6 digits | `random_int()` |
| Storage | HMAC-SHA256 keyed with `APP_KEY` | Never the code; destination also only as HMAC + masked display |
| Single use | Yes | `consumed_at` set on success |
| Expiry | 5 minutes | `OTP_TTL_MINUTES` |
| Max verification attempts | 5 | Counter is **committed before** a wrong-code error is raised (no rollback = no unlimited guessing); row is locked (`SELECT … FOR UPDATE`) against parallel guesses |
| Resend cooldown | 60 seconds | Resend replaces the code on the same challenge |
| Daily cap per destination | 10 sends / 24 h | Per mobile (registration) or per account (other purposes) |
| Daily cap per IP | 30 sends / 24 h | Cache-based limiter. Not for voting codes: the member is signed in and voters at one school share an address (Phase 18) |
| Purpose binding | registration, login (reserved), password_reset, voting_step_up, admin_mfa | A code for one purpose never verifies another |
| Context binding | Step-up codes are bound to `scope` + `scope_id` (e.g. election 7) | A code for one election never verifies another |
| Never logged / returned | Enforced by design + tests | Log redaction also masks `otp`, `code`, … keys; API responses carry only channel, masked destination, timers |
| No master OTP / bypass | None exists | |
| Fake channel | `fake`, **local/testing only** | Refused by `FakeOtpChannel` outside local/testing and by `ProductionGuard` |

**Channels (C-01):** tried in the order of `OTP_CHANNELS` (default `whatsapp,email`). No SMS, no voice.
- **WhatsApp** is used only if the user gave WhatsApp consent (C-15) **and** the configured driver delivers real messages through the Official Business API. Locally the `log` driver delivers nothing, so OTPs fall back to Email. Emails are written to `storage/logs/mail-*.log` by the local `log` mailer, which `ProductionGuard` forbids in production.
- **Email** is sent synchronously, so the code never enters a queue payload.
- **Mobile verification:** `users.mobile_verified_at` is set only when the OTP was delivered to the mobile (WhatsApp). An Email-delivered OTP verifies the email instead (C-01 sub-question, C-18).

## 3. Login (`App\Services\Auth\PasswordAuthenticator`)

| Rule | Default |
|---|---|
| Identifier (C-20) | Mobile (any common Indian format → E.164) **or** email (case-insensitive) |
| Generic errors | Unknown account, wrong password, inactive account and wrong audience all return `auth.failed`; the specific reason is only in `login_logs.reason` |
| Timing | A password hash check runs even for unknown accounts |
| Short-window throttle | 5 failed attempts / minute per identifier + IP |
| Lockout | 10 failures per identifier (from any IP) → locked for 15 minutes |
| Route limits (per IP) | login 10/min, admin-login 5/min, register 10/h, password-reset 10/h, otp-send 5/min, otp-verify 10/min, API 60/min |
| Password rehash | Rehashed on login if the cost settings changed |

## 4. Passwords

- Hashing: bcrypt (`BCRYPT_ROUNDS=12`) via Laravel's `hashed` cast.
- Policy (`Password::defaults()`): 10–128 characters, at least one letter and one digit. The compromised-password check (k-anonymity API) is **not** enabled — it would call an external service; enable only if approved.
- Super Admin seed password: at least 12 characters, from the environment only.
- Reset: OTP-based (WhatsApp/Email). The response is identical whether or not the account exists; cooldown/limit errors are not shown (they would reveal the account).

## 5. Sessions

| Rule | Implementation |
|---|---|
| Regeneration | `session()->regenerate()` on every login, admin MFA completion and registration completion |
| Invalidation on password change | `SessionInvalidator`: deletes the user's database sessions, rotates `remember_token`, revokes all Sanctum tokens; `auth.session` middleware ends any remaining session whose stored password hash no longer matches |
| Remember me | Members only, opt-in checkbox. **Never for administrators** |
| Logout | Session invalidated + CSRF token regenerated; logged |
| Cookies | Encrypted session, HttpOnly, SameSite=Lax; `SESSION_SECURE_COOKIE=true` required in production (`ProductionGuard`) |

## 6. Admin multi-factor authentication (SRS §20)

- **Mandatory on every admin login.** A correct password only starts a pending MFA step (10 minutes, stored in the session); the `admin` guard session is created only after the OTP is verified.
- **Method (interim, BD-33 pending):** one-time code over the OTP channels (WhatsApp with consent, otherwise Email). SMS is excluded. A TOTP authenticator can be added behind `AdminMfaService` if chosen.
- Too many wrong codes end the pending login; the administrator must start again.
- Separate guard (`admin`), separate login page, no remember-me, minimal noindex layout.

## 7. API authentication (`/api/v1/auth`)

- Sanctum bearer tokens, members only (admin accounts get the generic login failure), ability `member`, 7-day expiry (`SANCTUM_TOKEN_EXPIRATION`), token prefix `eams_`.
- The same services, validation and messages as the web flows; OTP codes are never in responses; 429 + `Retry-After` on cooldown / throttle.
- Password reset revokes all tokens.

## 8. Logging of authentication events (`login_logs`)

Events: `success`, `failure` (+ reason), `lockout`, `logout`, `mfa_challenge`, `mfa_success`, `mfa_failure`, `registered`, `password_reset`; guard `web` / `admin` / `api` / `registration` / `password_reset`; IP and user agent. The attempted identifier is stored only as an HMAC. Passwords and OTPs are never recorded. Rows are append-only (hash chain in Phase 26).

## 9. Production guard (`App\Support\ProductionGuard`)

The application refuses to boot in production when any of these hold: `APP_DEBUG=true`; `APP_URL` not HTTPS; mailer `log`/`array`; WhatsApp driver `log`/`fake`; OTP channel `fake`; `SESSION_SECURE_COOKIE` false; `SESSION_HTTP_ONLY` false.

## 9a. Authorization and audit (Phase 4 — details in `RBAC.md`)

- **Permission + scope on every action.** `Gate::before` resolves catalog permissions from the user's role (active administrators only; members never hold permissions; unknown abilities are denied; no blanket Super Admin bypass). Policies add the assignment scope: Election Officer → assigned elections; Verification Officer → assigned tasks; members → own records. Policies are guard-independent (web and API).
- **Escalation guards:** Super Admin's grants are fixed; member roles cannot be given permissions; nobody edits their own role; nobody grants a permission they do not hold; only catalog slugs are accepted.
- **Lock-out guards:** at least one active Super Admin always remains (row-locked check); nobody changes their own role or deactivates themselves.
- **Deactivation** ends every session, remember-me cookie and API token immediately; `account:admin` rejects the account on its next request.
- **New administrators** get a random password nobody knows and set their own through the OTP password reset. No password is shared, shown or recorded.
- **Audit:** `AuditLogger` writes append-only `admin_activity_logs` (and `election_audit_logs` for election entries) with actor, role, action, subject, old/new values, reason, IP and user agent. Values pass through the redaction list (passwords, OTPs, tokens, ballot selections are never stored). Hash chain: Phase 26.

## 9b. Reference data and imports (Phase 5)

- Masters, Location Master and membership plans are Super Admin screens by default (`masters.manage`, `locations.manage`, `plans.manage`); every change is audited with old / new values.
- Labels typed by administrators (master values, place names, plan names) are checked by `App\Rules\SafeLabel`: no control characters and no leading `= + - @` or space, so they stay safe when exported to CSV / Excel later.
- Fees are validated as plain decimal strings (`App\Support\Money`, bcmath) — no floats, no negative values, at most two decimals — and payments take amounts from the plan on the server only.
- Location CSV import: CSV extension and text MIME type only, size limit (`eams.location_import.max_file_kb`), row limit on the web (`max_rows_web`; larger files via the console command), UTF-8 required, throttled (10 uploads / minute), read from the temporary upload and never stored, all-or-nothing in one transaction, at most 50 errors reported and header names echoed truncated.
- Audit payloads never use the key `code` for business codes (it is on the redaction list for OTPs); they use `option_code`, `plan_code`, `location_code`.

## 9c. Membership application and private documents (Phase 6)

- One application per member account (`members.user_id` unique); administrator accounts cannot apply; mobile / email are the account's verified, unique values.
- Only an applicant's own Draft is editable; every save re-reads and row-locks the application; status, reference and other workflow columns are never taken from input (tested).
- Uploads: type sniffed from the content (form request + `finfo` in `PrivateFileStore`), image headers must be readable (`getimagesize`; only the profile photo is fully decoded, by re-encoding — identity-proof images are stored as uploaded, metadata included), PDFs must start with `%PDF-`, size / dimension limits from `eams.uploads`; random UUID file names on the `private` disk; the client name is kept only as sanitized metadata. Profile photos are decoded and re-encoded (EXIF / GPS and anything appended removed, orientation applied first).
- Streaming: only through `member.application.documents.file` (owner) and `admin.members.documents.show` (Super Admin or the assigned Verification Officer, never for a Draft, and only until the decision; every view audited as `member.document_viewed`). Responses: `nosniff`, `no-store`, `CSP: default-src 'none'; sandbox`; PDFs always as attachments. Other members get 404.
- Rate limits: uploads 10 / minute per account and 60 / hour per IP; start / submit 10 / minute; step saves 30 / minute.
- Registration Reference: 50 random bits (CSPRNG), unique index — cannot be guessed or enumerated.
- Payment gate: a paid plan is submitted only when a server-verified payment **for that plan** exists. (Until Phase 8 any paid registration payment counted: a cheap order that expired and was captured late could submit an application switched to an expensive plan. Fixed and tested — `PaymentPlanBindingTest`.)

## 9d. Payments (Phase 7)

- **Never paid from the browser alone.** Paid requires (a) a valid checkout signature (`HMAC-SHA256(order_id|payment_id, key_secret)`) **and** the gateway's own payment record (API), or (b) a signature-verified webhook, or (c) reconciliation through the API. In all cases the payment must be `captured` for **this** order with exactly the server's amount and currency; anything else is not paid and is flagged for review.
- **Amounts** come from configuration (plan fee) on the server; request fields such as amount, currency or purpose are ignored (tested). Money is handled as DECIMAL strings / integer paise — never floats.
- **Idempotency:** transaction rows are row-locked while a payment is applied; repeated callbacks / webhooks / reconciliation do nothing; unique keys on gateway order id, payment id, event id and receipt per transaction; one open order per payable (MySQL generated unique key).
- **Duplicates / late captures** are recorded (money was received) and flagged for an administrator's refund review; a late capture for a plan that is no longer selected is flagged `plan_changed` and not applied; refunds are recorded only (BD-11).
- **Secrets:** `RAZORPAY_KEY_SECRET` / `RAZORPAY_WEBHOOK_SECRET` stay on the server (never in pages, exceptions or logs — `key_secret`, `signature`, `webhook_secret` are on the log redaction list); the browser gets only the public key id and order id. Production refuses `rzp_test_` keys (test mode accepts test cards = fake money).
- **Webhook:** `POST /api/webhooks/razorpay`, signature-authenticated, no session / CSRF, rate-limited, size-limited; an invalid signature is answered 400 and its body is not stored.
- **Access:** a member sees only their own payments and receipts (others get 404); administrators need `payments.view`; re-checking with the gateway needs `payments.reconcile`; refund records need `payments.refund_record`; both are audited.
- **Checkout widget** is loaded from `checkout.razorpay.com` only on the checkout page (CSP allow-list in Phase 27).

## 9e. Verification and approval (Phase 8)

- Every action is authorized by `MemberPolicy` (permission + active assignment) in route middleware; Super Admin alone assigns. Officers see only assigned applications in the queue and in search; access ends with the decision.
- Decisions lock the member row; Membership IDs come from one atomic counter upsert with deadlock retry (`ConcurrentApprovalTest` runs real parallel processes).
- Documents belong to the application in the URL or the request is 404; replaced documents cannot be marked verified.
- Audited: `member.verification_started`, `member.document_reviewed`, `member.approved`, `member.rejected`, assignment changes.

## 9f. Membership card and public verification (Phase 9)

- QR token: 256 random bits (`random_bytes`), unique, hidden from serialization, never audited. It is the only way to verify — no lookup by number or id; every malformed or unknown token gives the same 404 page.
- The public page shows only `eams.card.verification_fields`, limited to a fixed set that contains no contact or identity data; withdrawn cards show nothing. Status is read live.
- `throttle:card-verify` 30 / minute per IP; `noindex` (meta and header), `no-store`, `no-referrer`.
- Regenerate / revoke need `cards.generate` / `cards.revoke` plus access to the member, lock the member row and are audited. The logo can only be a PNG / JPEG inside `public/`.
- Dependency: `endroid/qr-code` 6.0.9 (MIT) with `bacon/bacon-qr-code`, `dasprid/enum` (BSD-2) — T-05; `composer audit` clean on 2026-11-30.

## 9g. Membership management (Phase 10)

- `MemberPolicy` (permission + scope) on every route; the list, search and exports share one scoped query (`MemberDirectory`): Super Admin all, officers only assigned, Drafts never. Search needs `members.search`.
- Corrections: fixed field list; identity (mobile, email), status, numbers and plan cannot be changed; reason required; old / new values audited. Nobody corrects their own record.
- Renewal money: bound to one period and plan, amount from the plan, row-locked. It is never applied twice, to another period, or to a suspended member — it is recorded and flagged. While such a payment waits for review, a second one is refused.
- Export: cells are text, formula-like values get an apostrophe (`SpreadsheetSafe`); no date of birth, address or documents; audited; queued files are private, only for the requester, deleted after a day; permission is checked again in the job; the queued job is encrypted.
- Import: `.xlsx` only, size, unpacked size and row limits before parsing; formulas never calculated; external entities refused; visible only to the uploader; re-checked when it runs; all-or-nothing; the file is deleted afterwards (unconfirmed: after a day).
- Imported accounts have a random unknown password, no consent and no role.
- Dependencies: `maatwebsite/excel` 3.1.70 (MIT), `phpoffice/phpspreadsheet` 1.30.9 (MIT); `composer audit` clean on 2026-11-30.

## 9h. Member dashboard (Phase 11)

- No member id in any URL; every list is queried through the signed-in user. Other people's payments, receipts, documents and notifications are 404.
- Password change: current password, 5 wrong attempts per account lock it for 15 minutes (any address), new session id with the old one destroyed, other sessions, remember-me cookies and API tokens end; logged without any password.
- My Voting reads only the voter side (`voter_eligibility`, `voter_participations.has_voted`): no ballot, candidate, result, time of voting or reference hash (`MyVotingTest` checks the SQL and the source).
- Notifications show a fixed translated label; stored data is never printed.
- Own profile editing: field allow-list in the request and again in the service; Approved members only; audited.

## 9i. Two-person approval (Phase 12)

- Fail safe: an action needs a second person unless the server configuration names it exactly; it cannot be switched off in the admin panel. Unknown or undecided actions cannot be registered.
- Maker ≠ checker: service, screen and MySQL CHECK. Both must be active and hold the action's permission in scope at the moment of approval.
- Deciding and executing are one transaction; lock order subject → request. A failing action rolls everything back, stays open and is audited.
- Staleness is a SHA-256 over the canonical state; the proposed change is re-validated and must be identical.
- `ApprovalContext` is the only key to `execute()` and cannot be built without a stored approval by somebody else.
- Requests may hold election data but never ballot choices or secrets; the audit trail is redacted as usual.

## 9j. Elections (Phase 13)

- `ElectionPolicy` (permission + assignment) on every route; posts, rules and publication each need their own permission. Posts and rules of another election are 404.
- Locks are checked under the election row lock, with exact comparison; configuration can make them earlier, never later than the roadmap.
- A status changes only through `ElectionLifecycle`, one step forward. Published, final candidates and result publication need an `ApprovalContext` of the matching action for the very same election.
- Deadlines use server time where they matter; the scheduler only records the steps. A window includes its start and excludes its end.
- The publish request's fingerprint covers texts, schedule, posts, seats and post names.
- Public pages show announced elections only (a Draft is 404) and escape all texts.
- Announcement: Approved members with active accounts, once (marked under a lock), WhatsApp only with consent.

## 9k. Nominations (Phase 14)

- Members reach only their own nominations, documents and photos; anything else is 404. There is no route that edits a nomination.
- Eligibility, window, post, fee and duplicates are checked before any file is stored and again under the member's row lock; the unique key on election + post + member stops what is left.
- Member details, status, fee and Nomination ID come from the server; form values for them are ignored.
- The manifesto is the only HTML a user can write. `ManifestoHtml` keeps 13 formatting elements without any attribute — no links, images, styles or scripts — when storing, when showing and before it goes back into the editor. It is the only unescaped output in the views.
- Documents: private disk, type checked by content, size and number limits, streamed with `nosniff`; deleted again when the nomination is refused. Submitting is rate limited per member and IP.
- The fee is taken from the nomination's frozen amount. A fee that was not decided never counts as "no fee". Received money that cannot be applied is flagged and blocks a second charge until it is reviewed or refunded.

## 9l. Scrutiny and final candidate list (Phase 15)

- `NominationPolicy` (permission + assignment) on every route; nobody reviews or decides their own nomination. A Verification Officer's access ends with the decision or withdrawal.
- Documents: reviewers only, streamed with `nosniff`, every view audited; a document of another nomination is 404.
- Decisions and withdrawals run under the election (shared) and nomination row locks and check server time there; a status changes only along `NominationStatusMachine`.
- Scrutiny cannot be completed while a nomination is undecided or a fee can still be confirmed in time — also not by calling the lifecycle directly.
- The final list needs an `ApprovalContext` of `candidates_final_publish` for the very same election. The fingerprint covers candidates, names, membership statuses, every nomination, seats, dates and the order rule.
- Ballot order: alphabetical and manual orders are approved as they are; a random order is drawn with a CSPRNG only while the approved action runs, so neither person can influence or repeat it. The result is audited.
- Ballot options hold election, post, candidate and place — public information only.
- Public list: published, not withdrawn candidates; only fields of a fixed set that are also configured. Contact data, address and documents cannot be switched on. Photos are served only if permitted.

## 9m. Voter lists (Phase 16)

- `ElectionPolicy`: every step has its own permission plus assignment; a list of another election is 404. Amending is Super Admin only by default.
- Approve, publish, freeze and amend need an approved request of a second person. The fingerprint covers status, counts, reasons, rules, check value, the voting start and how many listed voters lost their membership.
- Check value: SHA-256 over election, version, rules, the parent version's check value and every entry. Compared when a step is requested, when it is approved, and before voting opens — a list changed in the database stops voting.
- Versions follow draft → approved → published → frozen → replaced; entries are append-only (`VoterListVersion`, `VoterEligibility`); MySQL allows one frozen version per election.
- An amendment is carried out exactly as approved (members and the rules' result at that moment) or not at all; it locks the election, so it cannot overlap the opening of voting, and is impossible after the first participation.
- Lists and exports hold membership number, name and result only; spreadsheet cells are text and formula-safe. Queued exports belong to one administrator and are deleted after a day.
- Members see only their own entry. Nothing here reads the ballot side.

## 9n. Voting and ballot secrecy (Phase 17 — details in `VOTING_AND_BALLOT_SECRECY.md`)

- The code that knows voters and the code that knows choices are separate directories that never mention each other; only the cast transaction and a check of totals use both. `VotingArchitectureTest` enforces it from the source code.
- A vote needs: signed-in own active account, entry on the frozen list, voting session opened with a fresh step-up code of this member for this election (one session per code), open window by server time at the start and right before the commit.
- Session tokens and confirmation references are stored as keyed hashes only.
- One vote per contest: row lock, unique key, and one member's requests one after the other.
- Choices never become part of a query text, an event, a log, an exception, a trace or a serialized value; parameters are marked `SensitiveParameter`; the slow query log is bypassed.
- Ballots carry a keyed integrity hash; boxes are sealed when voting closes, in the same transaction; seals, participations, ballots and ballot options cannot be changed through the application, and with `database/sql/ballot_protection.sql` not through the database account either.
- Votes per candidate are refused until the box is sealed.
- In production voting does not open if the general query log is on, the ballot table was changed, a trigger runs on votes or a recording tool is installed.

## 9o. Online voting (Phase 18)

- Every step checks account, eligibility, window and session again; what finally decides is `BallotCastService`.
- Session token: 256 random bits; website in an encrypted, HttpOnly, SameSite=Strict cookie limited to `/member/voting` (Secure in production), API in the header `X-Voting-Session`. 15 minutes, 5 minutes idle, one per member and election, ends with sign-out. The sign-in session id is renewed after the code.
- The confirmation screen cannot be skipped: `BallotConfirmation` is a keyed hash over the choices, the session and a random key that is also the idempotency key. It is not stored and cannot be read.
- Choices are never flashed, redirected, cached or put into an address; GET on the POST addresses only leads back to the ballot.
- Pages: `Cache-Control: no-store, private`, `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `Referrer-Policy: same-origin`. A page whose session ended is left by JavaScript.
- Nothing a browser loads after the choice depends on it (no photo on the confirmation page, same queries), and the size of the pages is padded.
- Limits per account: 60 requests and 10 code requests / checks per minute, plus the limits of the one-time codes.
- API: Sanctum token with ability `member`, active account, no administrators — checked on every request (`EnsureApiMember`).
- Messages about voting are given the election only.

## 9p. Counting and results (Phase 19)

- `ElectionPolicy`: count, verify, decide ties, approve and publish each have their own permission plus assignment. Deciding ties, approving and publishing are Super Admin only by default and need a second person.
- The count runs once, only for a closed election whose ballot boxes are all sealed and pass the integrity check. It asks the ballot store for numbers per candidate — never for single ballots — and nothing connects a number to a voter.
- Check values: the count digest covers every seal and every number; the result digest also covers ranks, winners and decisions. Verification must reproduce the count digest from the ballots; approval and publication are bound to the result digest, so a result that changed after a request or after its approval cannot be approved or published.
- The system never chooses among candidates with equal votes or without votes.
- Results are public only when their rows are published; the public page, PDF and API show names, votes and turnout — no membership numbers, no contact data, nothing about who voted.
- Approval and publication count again from the ballots right before they run; a result that the ballots no longer give is refused.
- Rows are immutable: numbers from the count on, everything from publication on (application level; database triggers: Phase 26).

## 10. Accepted trade-offs and open items

| Item | Status |
|---|---|
| Registration reveals that a mobile/email "cannot be used for a new account" (needed for usability) | Accepted: deliberately vague wording + rate limit 10/hour per IP. Login and password reset never reveal accounts |
| WhatsApp provider not chosen (BD-34) → OTPs go by Email → members' mobiles stay unverified until a BSP is configured | Open (C-01, BD-34) |
| Admin MFA method | Interim OTP; BD-33 open |
| Officer default permissions | Proposed (BD-42, C-06, C-21); editable by Super Admin |
| Audit rows protected only at the application level (Eloquent append-only) | Database-level protection and hash chain in Phase 26 |
| Mobile not verified when the account OTP went by email | Interim: submission allowed (switch `EAMS_REQUIRE_VERIFIED_MOBILE`); verifiers see the status (Phase 8); C-01 / BD-34 |
| Malware scanning of uploads | Not in SRS; files are never executed or rendered inline (PDF) — revisit in Phase 27 |
| Reconciliation needs the scheduler | `php artisan schedule:run` every minute (cron / Task Scheduler) — deployment, Phase 37; until then run `php artisan eams:payments:reconcile` manually |
| Webhook payloads contain payer contact details | Stored (hidden attribute) for reconciliation evidence; retention decided with BD-31 (Phase 35) |
| OTP-only login | Not enabled (C-20) |
| Security headers (CSP, HSTS, frame options), file-upload hardening | Phase 27 (and the phases that add those features); formula-injection protection done for member exports (Phase 10); XSS sanitizer for the manifesto done (Phase 14) |
| One person with two administrator accounts could approve alone; a Super Admin can create accounts | Account creation is audited; organizational control — BD-49 |
| Approval rows are protected at application level only | Database-level protection in Phase 26 |
| Member search text is part of the page address | Same as the payment search; admin panel only, HTTPS in production — review in Phase 27 |
| A privileged database operator could connect participation and ballot through transaction logs | Documented with countermeasures (`VOTING_AND_BALLOT_SECRECY.md` §7); acceptance by the organization and the independent auditor open (Phase 36) |
| Captcha / bot detection | Not in SRS; not added |
