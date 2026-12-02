# Development Status

Updated after every phase. Status values: `NOT_STARTED` · `IN_PROGRESS` · `BLOCKED` · `COMPLETED` · `NEEDS_REVIEW`.

## Overview

| Phase | Name | Status |
|---|---|---|
| 0 | Project Audit & SRS Clarification | COMPLETED — architecture (T-01 … T-11) approved 2026-11-29; SRS §27 sign-off items still open (tracked) |
| 1 | Project Foundation | COMPLETED 2026-11-29 — 102/102 tests pass on MySQL `eams_testing`; open: C-08 Hindi PDF engine decision, `eams` schema default collation (user action) |
| 2 | Database Architecture | COMPLETED 2026-11-29 — 175/175 tests pass on `eams_testing`; applied to `eams` (batch 2) and reference data seeded, on owner approval; no Super Admin yet (`SUPER_ADMIN_*` not set) |
| 3 | Authentication & OTP | COMPLETED 2026-11-29 — 249/249 tests pass on `eams_testing`; migration applied to `eams` (batch 3) on owner approval; interim decisions in `SRS_CLARIFICATIONS.md` §E |
| 4 | RBAC, Central Administration & Audit Foundation | COMPLETED 2026-11-29 — 319/319 tests pass on `eams_testing`; data migration applied to `eams` (batch 4) on owner approval; officer default grants PROPOSED (BD-42) |
| 5 | Master Data, Location Master & Membership Plans | COMPLETED 2026-11-29 — 367/367 tests pass on `eams_testing`; migration applied to `eams` (batch 5) on owner approval; no plans or locations yet (BD-03, BD-44) |
| 6 | Member Registration | COMPLETED 2026-11-29 — 404/404 tests pass on `eams_testing`; no migration (nothing to apply to `eams`); interim answers C-01/BD-34, C-02, C-13, C-17, C-23, C-24, BD-02, BD-04, BD-06 in §E |
| 7 | Membership Payment System | COMPLETED 2026-11-29 — 442/442 tests pass on `eams_testing`; no migration (nothing to apply to `eams`); payments off until Razorpay keys are set; interim answers BD-04, BD-10, BD-11, BD-12 in §E |
| 8 | Membership Verification & Approval | COMPLETED 2026-11-30 — 460/460 tests pass on `eams_testing`; no migration; fixed a Phase 7 fee bypass and counter deadlock; BD-45 open |
| 9 | Digital Membership Card & QR Verification | NEEDS_REVIEW 2026-11-30 — 475/475 tests pass on `eams_testing`; no migration; Hindi card PDF open (C-08) |
| 10 | Membership Management | COMPLETED 2026-11-30 — 546/546 tests pass on `eams_testing`; no migration; renewal, expiry job and member self-editing built but **off** until BD-05 / BD-07 are decided |
| 11 | Member Dashboard | COMPLETED 2026-11-30 — 578/578 tests pass on `eams_testing`; no migration; member screens checked in a browser; election items show data or an empty state until Phases 13–19 |
| 12 | Maker-Checker Framework | COMPLETED 2026-11-30 — 610/610 tests pass on `eams_testing`; no migration; framework only (the election actions register with it in Phases 13–19); BD-27 interim: every action needs a second person |
| 13 | Election Management | COMPLETED 2026-11-30 — 669/669 tests pass on `eams_testing`; no migration; publication through two-person approval; announcement messages off until C-04 / BD-34; interim answers in §E |
| 14 | Candidate Nomination | COMPLETED 2026-11-30 — 752/752 tests pass on `eams_testing`; no migration; new package `symfony/html-sanitizer` (T-06); interim answers BD-04, BD-13, BD-14, BD-15, BD-52, BD-53 in §E |
| 15 | Nomination Scrutiny, Withdrawal & Final Candidate List | COMPLETED 2026-12-01 — 800/800 tests pass on `eams_testing`; no migration; final list through two-person approval; interim answers C-06, BD-09, BD-16, BD-17, BD-18, BD-54 … BD-57 in §E |
| 16 | Voter Management | COMPLETED 2026-12-01 — 846/846 tests pass on `eams_testing`; no migration; approve / publish / freeze / amend through two-person approval; interim answers C-19, BD-19, BD-21, BD-58 … BD-63 in §E |
| 17 | Ballot Secrecy Architecture | COMPLETED 2026-12-01 — 920/920 tests pass on `eams_testing`; no migration; design and residual risks in `VOTING_AND_BALLOT_SECRECY.md`; interim answers C-10, C-11, C-14, BD-23, BD-24, BD-63 … BD-65 in §E |
| 18 | Online Voting | COMPLETED 2026-12-02 — 968/968 tests pass on `eams_testing`; no migration; website and API; interim answers C-04, C-11, C-14, BD-64, BD-66, BD-67 in §E |
| 19 | Vote Counting & Election Results | COMPLETED 2026-12-02 — 1018/1018 tests pass on `eams_testing`; no migration; approval and publication through two-person approval; Hindi result PDF open (C-08); interim answers BD-17, BD-26, BD-30, BD-68 … BD-72 in §E |
| 20 | Notification System | NOT_STARTED — next |
| 21 – 39 | — | NOT_STARTED |

---

## Phase 19

**Phase:** 19
**Name:** Vote Counting & Election Results

**Status:** COMPLETED (2026-12-02) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Automatic count per candidate and post, only after voting has closed, every ballot box sealed and intact; counted once, the numbers can never change
- [x] Winners by seats; equal votes at the last seat and posts without a single vote are **not** decided by the system ("decision needed")
- [x] Authorized decision of a tie: one person proposes who is elected among the candidates concerned, as the adopted rule (in words) says; a second person approves; recorded with rule and reason
- [x] Result verification: counted again from the sealed ballots, same numbers and same check value; anything else stops the result
- [x] Result approval and result publication, each by two people; both count again first; publication on or after the Result Date; published exactly as approved
- [x] Published results cannot be changed or deleted
- [x] Public Election Results page and election history, member dashboard, turnout per post, result PDF, API `/api/v1/results`
- [x] Result Published notification (website; WhatsApp and email prepared, C-04), once
- [x] Record of every step (`election_result_logs`) and audit trail

**Left to later phases:** admin-managed templates and channels (20), other public pages (21), dashboard statistics (23), result and turnout reports and exports (24), hash chain of the logs (26), counting accuracy tests at full size (31), dispute process (BD-30).

**Roadmap tests:** `ResultCountTest` (known dataset, position-wise, zero votes, before close, recount, several seats), `ResultCalculatorTest`, `ResultApprovalTest` (tie with and without an adopted rule, publish without approval, audit log), `ResultPagesTest` (pages, permissions, PDF, API, notification).

**Tests:** full suite **1018 passed, 23,093 assertions, 0 failed**; `pint --test` passes. 82 protections were broken on purpose, one at a time, in a throw-away copy: 74 noticed by a test; 8 have a second safeguard behind them that refuses the same thing.

**Browser check:** count, tie decision by a second administrator, verification, approval and publication through the approval pages; public result page, list and PDF; Hindi and phone width; the member's results and notifications — on a separate server with `eams_testing` and made-up rows, removed afterwards.

**Found and fixed during checks:**
- A translation file named `results` broke the page-number bar of every long list (Laravel uses "results" as a text key): renamed to `election_results`; the bar now also speaks Hindi (`lang/hi.json`).
- Approval and publication relied on the last verification only: both now count again from the ballots first.
- The result lists showed the planned Result Date instead of the moment of publication.
- "by authorized decision" also stood at the candidate who was not elected; the person approving the result did not see which winner came from a decision.
- The public menu wrapped onto two lines on laptop screens.

**Issues:**
- A tie-breaking rule is text (BD-26): the system applies none. With or without it, two authorized people decide.
- Contests with several seats are counted by the same rule, but cannot be published as elections until C-10 is confirmed.
- A result PDF with a Hindi name is refused (C-08); the page shows the result in both languages.
- A published result cannot be corrected: the dispute and recount process is undecided (BD-30).
- Nothing moves an election to "Archived" (BD-72).

**Open Business Decisions:** C-04, C-08, C-10, BD-17, BD-26, BD-30, BD-68 (new: who is told about the result), BD-69 (new: post without votes), BD-70 (new: who decides a tie), BD-71 (new: what the public result shows), BD-72 (new: archiving).

**Next Phase:** Phase 20 — Notification System

---

## Phase 18

**Phase:** 18
**Name:** Online Voting

**Status:** COMPLETED (2026-12-02) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Member login → one-time code for this election → eligibility → ballot by post → confirmation screen → submission → confirmation reference (SRS §11.1), English and Hindi, phone width; every choice has a label and every post a legend (keyboard, screen readers)
- [x] "Vote now" on the dashboard, Available Elections and My Voting, only while voting is open and something is left to vote for
- [x] Voting session: 15 minutes, 5 minutes without activity, ends with sign-out, "Leave voting" and the voting end; a new code is needed afterwards
- [x] The confirmation screen is enforced by the server: only choices with its proof, for this session, are cast
- [x] Double click, reload and repeated requests: one vote, the same reference again (idempotency key, row lock, unique key)
- [x] Choices only in two POST bodies and in the pages that answer them: not in an address, session, cookie, cache, queue, log or flash; pages `no-store`, not framed; page size padded; no request of the browser depends on the choice
- [x] A post without a choice is not voted on and can be voted on later (C-11); no NOTA, no abstain vote
- [x] Voting Started (website; WhatsApp and email prepared, C-04) to everybody on the frozen list, once
- [x] Voting Confirmation (website and email): election only — no choice, post or reference
- [x] API `/api/v1/voting/*` for the future Android app with the same rules

**Left to later phases:** counting and results (19), admin-managed templates and channels (20), turnout on the dashboard (23), OpenAPI document (25), audit chain (26), security headers for all pages (27), load tests (32), independent security test (36), HTTPS and proxy settings (37).

**Roadmap tests:** `VotingPagesTest`, `VotingApiTest` (eligible, not eligible, not listed, code, expired session, before / after the window, again, other-contest choice, reference), `BallotCastTest` (window at commit), `ConcurrentVotingTest` (parallel duplicates → one ballot), `VotingNotificationsTest` (no choice), `BallotConfirmationTest`, `VotingSessionTest`.

**Tests:** full suite **968 passed, 22,176 assertions, 0 failed**; `pint --test` passes. 84 protections were broken on purpose, one at a time, in a throw-away copy: 83 noticed by a test; the remaining one (the form of the proof's key) has a second safeguard behind it: the proof's signature refuses the same thing.

**Browser check:** dashboard button, code (wrong and right), ballot, confirmation, double click on Submit (one vote, one message), references, other posts later, Hindi, phone width, session warning and automatic exit, a member who is not on the list, addresses typed by hand; server log, session files and mail log hold no choice — on a separate server with `eams_testing` and made-up rows, removed afterwards.

**Found and fixed during checks:**
- Loading the photo of the chosen candidate on the confirmation page would have told the web server's access log whom it shows: no photo there.
- The size of the encrypted confirmation page would have hinted at the chosen name: random padding.
- At the exact second of the voting end the start page did not say that voting had ended.
- The empty circles on the ballot were too pale; a session that had ended said nothing about it.

**Issues:**
- One-time codes go by email until a WhatsApp provider is chosen (C-01, BD-34); up to 10 codes per account and day.
- A browser's own memory, malware or somebody looking over the shoulder is outside the system (`VOTING_AND_BALLOT_SECRECY.md` §7).
- Without HTTPS (local development) the session cookie is not `Secure`; production refuses that (`ProductionGuard`).
- Voting window extension after an outage does not exist (BD-29).

**Open Business Decisions:** C-04, C-10, C-11, C-14, BD-29, BD-34, BD-64, BD-66 (new: who is told that voting has started), BD-67 (new: email for the voting confirmation).

**Next Phase:** Phase 19 — Vote Counting & Election Results

---

## Phase 17

**Phase:** 17
**Name:** Ballot Secrecy Architecture

**Status:** COMPLETED (2026-12-01) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Voter side: `VoterEligibilityService` (frozen list only), `VotingSessionService` (fresh step-up code of the same member and election, once; hashed token; ends with voting), `ParticipationLedger`, `ConfirmationReference`
- [x] Ballot side: `AnonymousBallotStore`, `BallotIntegrity` (keyed hash), `BallotBoxSealService`
- [x] `BallotCastService`: one transaction — participation and anonymous ballot together or not at all; window checked at the start and right before the commit; one vote per contest; other voters are never held up
- [x] Ballot boxes are sealed in the same transaction that closes voting; reproducible digest over ballots sorted by random id; `eams:voting:check-boxes`
- [x] No choice in logs, query log, query events, exceptions, traces, dumps, queue, session or audit trail; slow query log bypassed
- [x] Votes per candidate refused until the box is closed and sealed
- [x] Architecture rules checked from the source code: the two sides do not know each other
- [x] `eams:voting:secrecy-check`; in production voting does not open on a server that records choices
- [x] `database/sql/ballot_protection.sql` (triggers and grants for the DBA), `docs/VOTING_AND_BALLOT_SECRECY.md` with the residual risks

**Left to later phases:** voting screens, OTP screens, notifications and API (18), counting and results (19), turnout on the dashboard (23), hash chain of the audit trail (26), concurrency and load tests at full size (31, 32), independent audit (36), production server settings (37).

**Roadmap tests:** `BallotSchemaTest`, `BallotIdTest` (columns, relationships, ids, timestamps), `BallotSecrecyTest` (logs), `CastAtomicityTest` (rollback both ways), `BallotCastTest`, `BallotBoxSealTest` (seal, tampering), `ConcurrentVotingTest` (parallel processes), `VotingSessionTest`, `SecrecyCheckTest`, `VotingArchitectureTest`, `BallotPaperTest`.

**Tests:** full suite **920 passed, 20,517 assertions, 0 failed**; `pint --test` passes. 110 protections were broken on purpose, one at a time, in a throw-away copy: 102 noticed by a test; 8 have a second safeguard behind them that refuses the same thing. Where two locks protect the same thing, both were removed together: noticed. Parallel processes: 8 requests of one member → 1 ballot; 8 members at once → 8 accepted; 10 members racing the close → every confirmed vote is in the sealed box; the close waits for a vote that is being stored.

**Browser check:** none — this phase has no screens.

**Found and fixed during checks:**
- A repeated attempt after a deadlock inside an outer transaction could have stored a vote without a transaction: repeated only if the cast transaction is the outermost one.
- Locking rows that do not exist yet would have made voters deadlock each other: rows are created first and then locked by their key; sessions are ended by primary key.
- The secrecy check could not read the server settings (`SHOW VARIABLES` takes no bound values) and reported an error instead of passing.

**Issues:**
- Residual risk: a privileged database operator could connect both sides through transaction logs (`VOTING_AND_BALLOT_SECRECY.md` §7). Needs the acceptance of the organization and the independent auditor.
- On this computer `eams:voting:secrecy-check` shows four warnings: binary log kept 30 days, no `VOTING_INTEGRITY_KEY`, `zend.exception_ignore_args` off, triggers not applied. Fine for development; to be done for production (Phase 37).
- The triggers cannot be created with the application's account (binary log is on); their syntax was checked by MySQL 8.0.41, they were not run.
- `VOTING_INTEGRITY_KEY` (or `APP_KEY`) must not change once votes exist.

**Open Business Decisions:** C-10, C-11, C-14 / BD-23, BD-24, BD-63, BD-64 (new: one voting session per member), BD-65 (new: what happens if a ballot box fails its check).

**Next Phase:** Phase 18 — Online Voting

---

## Phase 16

**Phase:** 16
**Name:** Voter Management

**Status:** COMPLETED (2026-12-01) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Eligibility rules per election: cut-off, minimum membership, validity, which fee, candidates — all must be decided, nothing is assumed
- [x] Generation: everybody who has ever been a member, eligible or not with one reason; large memberships on the queue; every generation is a new version, earlier unfrozen ones are replaced
- [x] Review: entries with filter, reason and search; members who lost their membership since are shown
- [x] Approve → publish → freeze, each with a second person, its own permission and in this order; nothing after the voting start
- [x] Frozen list immutable; check value (SHA-256) over rules and every entry, verified at every step and before voting opens
- [x] Amendment after the freeze: permission, reason, second person, new frozen version, audit; the rules' result is shown for every member
- [x] Version history and differences; PDF / Excel / CSV export (audited, large ones on the queue)
- [x] Members see their own entry from publication on — nobody else's, no public list

**Left to later phases:** casting votes on the frozen list (17, 18), turnout reports (24), hash chain of the audit trail (26).

**Roadmap tests:** `VoterEligibilityRulesTest`, `VoterListGenerationTest`, `VoterListFreezeTest`, `VoterListAmendmentTest`, `VoterListVersionTest`.

**Tests:** full suite **846 passed, 19,322 assertions, 0 failed**; `pint --test` passes. 82 protections were broken on purpose, one at a time, in a throw-away copy: all 82 are noticed by a test.

**Browser check:** rules, generation, entries, approval by a second person, publication, freeze, amendment, comparison, export, member view, Hindi, phone width — on a separate server with `eams_testing` and made-up rows, removed afterwards.

**Issues:**
- Without the four rule values (BD-19, BD-58, C-19) no list can be generated.
- A list cannot be frozen or amended at or after the voting start (BD-62).
- A listed voter who loses the membership afterwards stays on the list until an amendment (BD-63).
- A Hindi name makes the PDF impossible (C-08); Excel and CSV work.

**Open Business Decisions:** C-19, BD-19, BD-20, BD-21, BD-58 (new: must the membership be valid), BD-59 (new: status on the cut-off and now), BD-60 (new: how the duration counts), BD-61 (new: amendments), BD-62 (new: changes after the voting start), BD-63 (new: membership lost after the list).

**Next Phase:** Phase 17 — Ballot Secrecy Architecture

---

## Phase 15

**Phase:** 15
**Name:** Nomination Scrutiny, Withdrawal & Final Candidate List

**Status:** COMPLETED (2026-12-01) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Review queue: Super Admin all, Election Officer assigned elections, Verification Officer assigned nominations; search, status and election filter
- [x] Nomination page with private documents (reviewers only, every view audited)
- [x] Start review → document check → approve or reject; reason mandatory; from the Scrutiny Date until scrutiny is completed, by server time; decisions final
- [x] Approval only if the documents are recorded as in order, the member is still Approved and the fee still stands; creates the candidate
- [x] Nomination Decision message (Email; WhatsApp only with consent, template and a real provider)
- [x] Candidate withdrawal until the Withdrawal Date, without approval; also for unpaid nominations
- [x] Complete scrutiny (a person decides; nothing undecided and no fee payment running) → Withdrawal Period
- [x] Final candidate list at / after its date through two-person approval; the checker sees names, order and open points; any change makes the request invalid
- [x] Ballot options from the final list; order alphabetical (default), random (drawn when published) or manual (approved exactly as entered)
- [x] Public Candidate List with a configurable allow-list (default: name and membership number)
- [x] Posts without or with too few candidates are shown to both people; nothing is decided

**Left to later phases:** voter list (16), voting on the ballot options (17, 18), uncontested posts and results (19), other public pages (21), candidate reports (24).

**Roadmap tests:** `NominationReviewTest` (approve, reject with reason, unassigned officers, notification, audit), `NominationWithdrawalTest` (before / after the deadline), `FinalCandidateListTest` (list, withdrawn / rejected, ballot options, order), `Feature/Public/CandidateListTest` (only permitted fields).

**Tests:** full suite **800 passed, 18,359 assertions, 0 failed**; `pint --test` passes. 71 protections were broken on purpose, one at a time, in a throw-away copy: 70 caught; one (order rule in the request's fingerprint) has a second safeguard behind it that refuses the same change.

**Browser check:** queue, review, reject without reason, document check, approval, candidates page, manual order with a repeated place, request, approval by a second person, public list, withdrawal, Hindi, phone width — on a separate server with `eams_testing` and made-up rows, removed afterwards.

**Found and fixed during checks:**
- A post without candidates crashed the candidate list.
- Hindi used two words for candidate (उम्मीदवार / प्रत्याशी) — now प्रत्याशी everywhere.

**Issues:**
- Voting cannot open if a post has no candidate (BD-17).
- A published final list cannot be changed; a candidate who loses the membership stays on it (BD-56).
- Fees of rejected or withdrawn nominations are not refunded automatically (refunds are recorded by hand, Phase 7).

**Open Business Decisions:** C-06, BD-09, BD-14, BD-16, BD-17, BD-18, BD-54 (new: list after the voting start), BD-55 (new: changing a decision), BD-56 (new: candidate no longer an approved member), BD-57 (new: meaning of the Scrutiny Date).

**Next Phase:** Phase 16 — Voter Management

---

## Phase 14

**Phase:** 14
**Name:** Candidate Nomination

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Nomination form with exactly the six SRS §9 fields; the sixth (fee) is a payment, not an input
- [x] Member details of §9.1 fetched from the registration profile, shown read-only and frozen at submission
- [x] Only Approved members; only elections whose nomination window is open by server time; only active posts with a decided fee; no repeated post; one post per election unless the election's rule allows more
- [x] Manifesto editor (bold, italic, underline, lists); strict sanitizer when stored and when shown
- [x] Supporting documents on the private disk, checked by content; removed again if the nomination is refused
- [x] Fee per election or post, set in a Draft; must be decided before publication (0 = no fee); part of what the second person approves; fixed from publication
- [x] No fee → Submitted with Nomination ID; fee → Payment Pending, ID when the payment is confirmed
- [x] Late, duplicate or no longer applicable payments are recorded and flagged; nobody is charged twice while received money waits for review
- [x] Nomination ID `NOM-` + 10 random characters, unique
- [x] Status history, audit, confirmation by Email (WhatsApp only with consent, template and a real provider)
- [x] My Nominations: list, detail, documents, continue payment; "Apply" on the election list only where this member can apply

**Left to later phases:** scrutiny, approve / reject, withdrawal, final candidates (15), public candidate list (15, 21).

**Roadmap tests:** `NominationTest` (form, details, eligibility, window, posts, duplicates, XSS, files, own data, IDs), `NominationFeeTest` (configuration, payment flow, zero fee, late and repeated payments), `ManifestoHtmlTest` (31 attack strings).

**Tests:** full suite **752 passed, 17,312 assertions, 0 failed**; `pint --test` passes. 45 protections were broken on purpose in a throw-away copy: all 45 are noticed by a test.

**Browser check:** form, editor, errors, submission with and without a fee, detail, Hindi, phone width; admin fee card — on a separate server with `eams_testing` and made-up rows, removed afterwards.

**Found and fixed during checks:**
- After a validation error the unsanitized manifesto was put back into the editor — now always sanitized before it is shown.
- Form values that are not text (arrays) caused an error page — now a normal validation error.
- "Apply" was offered to members who could not apply any more.
- Hindi times called 10:00 AM "दोपहर" (noon / afternoon; Carbon's wording) — now पूर्वाह्न / अपराह्न everywhere.

**Issues:**
- Nominations with a fee stay Payment Pending until Razorpay is configured.
- An unpaid nomination cannot be withdrawn or replaced until Phase 15.
- A member whose validity date has passed but whose status is still Approved can nominate while the expiry job is off (BD-05, C-12); reviewers decide.

**Open Business Decisions:** BD-04 (Nomination ID), BD-05 / C-12, BD-13, BD-14, BD-15, C-04 / BD-34, BD-52 (new: which fields are required), BD-53 (new: when a fee counts as paid in time).

**Next Phase:** Phase 15 — Nomination Scrutiny, Withdrawal & Final Candidate List

---

## Phase 13

**Phase:** 13
**Name:** Election Management

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration (the tables exist since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] Create / edit elections with exactly the SRS §8.1 fields (texts in Hindi and English, Indian time in, UTC stored); unique code, fixed after creation; National only
- [x] Schedule order checked on every save, also across dates that are still empty
- [x] Posts and seats from the three SRS positions; eight election rules (only points the SRS or a decision names), each "not decided" until set
- [x] Publication through two-person approval; the checker sees everything that becomes public, any later edit makes the request invalid
- [x] Progressive locks: texts, schedule, posts from publication; rules step by step; never later than the roadmap's points
- [x] Lifecycle: one step at a time, forward only; publishing steps impossible without the matching approval; time-driven steps by `eams:elections:advance` (every minute), safe to repeat, catch up after an outage; voting never opens without a frozen voter list and candidates, or after its end
- [x] Windows by server time, independent of the scheduler (`ElectionLifecycle::nominationsOpen / votingOpen`)
- [x] Announcement to approved members, once; "Send announcement" if no channel was available at publication
- [x] Public pages Elections, Election Schedule and election detail (announced elections only)
- [x] Officer assignment (Phase 4) shown on the election; status history and election audit trail

**Left to later phases:** nomination fee and nominating (14), scrutiny → withdrawal → final candidates (15), voter list (16), counting and results (19), throttled bulk messages (20), all other public pages (21).

**Roadmap tests:** create / update, unique code, schedule, officer scope, locked fields, audit — `ElectionManagementTest`, `ScheduleValidationTest`; positions, seats, rules — `ElectionConfigurationTest`; lifecycle, announcement, public pages — `ElectionLifecycleTest`; officer assignment — `ElectionOfficerAssignmentTest` (Phase 4).

**Tests:** full suite **669 passed, 16,215 assertions, 0 failed**; `pint --test` passes. 38 protections were broken on purpose in a throw-away copy: 37 caught; one (foreign post in the rules form) has a second safeguard behind it, so removing it changes nothing.

**Browser check:** admin list, detail, edit, rules, adding a post, requesting publication; public pages; phone width — on a separate server with `eams_testing` and made-up rows, removed afterwards. Fixed: the public header was squeezed on desktop by a Phase 11 style.

**Issues:**
- The announcement sends nothing until Email (C-04) or WhatsApp (BD-34) is confirmed and switched on; it can be sent later from the election page.
- Time-driven steps need the scheduler (`php artisan schedule:work` locally).
- A published election cannot be changed, cancelled or postponed at all (BD-28).

**Open Business Decisions:** C-03, C-04, C-10, C-25, BD-13, BD-14, BD-18, BD-19, BD-20, BD-22, BD-26, BD-28, BD-50 (new: who receives the announcement), BD-51 (new: which parts may change after publication).

**Next Phase:** Phase 14 — Candidate Nomination

---

## Phase 12

**Phase:** 12
**Name:** Maker-Checker (Two-Person Approval) Framework

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration (the table exists since Phase 2); nothing to apply to `eams`.

**Completed:**
- [x] `ApprovalService`: request → another person approves or rejects (comment required) → only then the action runs, in one transaction
- [x] Maker ≠ checker in the service, the screen and the database; both need the action's permission and scope, the checker also `approvals.check`; a maker who lost the right blocks approval
- [x] Snapshot of the change and reason; the request's content can never be changed, reopened or deleted; exactly the approved change runs or nothing
- [x] Stale requests (fingerprint of the record) and expired requests can never run; `eams:approvals:expire`
- [x] Catalog of the twelve candidate actions (`config/approvals.php`), second person on for all; cancellation, schedule change after publication and voting-window change cannot be registered until decided (BD-28, BD-29)
- [x] Approval queue and detail screens (scoped), menu "Approvals", read-only overview in Settings, Hindi and English
- [x] Every step audited, also on the election's own trail; refused self-decisions and failed executions too

**How later phases use it:** implement `ApprovableAction`, register it with `ApprovalActions` in `AppServiceProvider`, start the action only with `ApprovalService::submit()`. `execute()` receives an `ApprovalContext` that cannot be created without a valid approval.

**Roadmap tests:** all six — `MakerCheckerTest`; parallel decisions with real processes — `ConcurrentDecisionTest`.

**Tests:** full suite **610 passed, 14,702 assertions, 0 failed**; `pint --test` passes. 28 protections were broken on purpose in a throw-away copy; all are caught (one needed a better test, added).

**Browser check:** sign-in, queue, stale and open request, confirmation prompts, approval carried out, Settings, and the Phase 10 member list / profile / correction / import screens — on a separate server with `eams_testing` and a test action, removed afterwards. Fixed: column label "Now" after a decision.

**Issues:**
- No real election action exists yet, so the queue stays empty until Phase 13.
- With one Super Admin only, requests that only Super Admins may decide cannot be approved: at least two people are needed.
- One person holding two administrator accounts could approve alone. Accounts are created by a Super Admin and audited; not preventable here.

**Open Business Decisions:** BD-27 (which actions), BD-49 (new: who may check, how long requests stay open), BD-28, BD-29, C-21 (second approval for memberships not switched on).

**Next Phase:** Phase 13 — Election Management

---

## Phase 11

**Phase:** 11
**Name:** Member Dashboard

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration; nothing to apply to `eams`.

**Completed:**
- [x] Dashboard and side menu with exactly the fourteen SRS §6 items, in its order (`App\Support\MemberMenu`), in Hindi and English
- [x] My Profile, Edit Profile (closed until BD-07), My Membership, Download ID Card, Renewal, Payment History, Receipts (view + PDF)
- [x] Password Management: current password required, limited per account, other devices and API tokens signed out, new session id, logged
- [x] Notifications: own website notifications, fixed label per event, mark as read / all, unread badge
- [x] Available Elections (announced, not over), My Nominations, My Voting (voted / not voted only), Election Results (published only), Support Tickets: own data or an empty state
- [x] Every query limited to the signed-in member; no member id in any URL

**Until later phases:** nominating (14), voting and the confirmation reference (18), result figures and PDF (19), notification templates (20), creating and answering tickets (22), own eligibility status (16).

**Roadmap tests:** all items reachable, own data only, ID card and receipts download — `DashboardTest`; password change — `PasswordChangeTest`; My Voting never shows the choice (also: never queries the ballot box) — `MyVotingTest`.

**Tests:** full suite **578 passed, 13,883 assertions, 0 failed**; `pint --test` passes. 24 protections were broken on purpose in a throw-away copy; all are caught. One test (new session id) was found to prove nothing and was replaced.

**Browser check (first in this project):** all member pages in English, several in Hindi, phone width, and a real password change with a second device — on a separate server using only `eams_testing` with made-up rows, removed afterwards. Found and fixed:
- the side menu was squeezed on desktop widths (shared with the admin panel, since Phase 1);
- a long organization name made phones zoom out.

**Issues:**
- `ORG_NAME_HI` (and some comments) in the local `.env` are garbled (saved twice in a wrong encoding), so Hindi pages show a garbled organization name. `.env` belongs to the owner and was not changed; `.env.example` is correct.
- Admin screens, a real profile photo on the profile page and the checkout page were not looked at in a browser.

**Open Business Decisions:** BD-07, BD-23 / C-14 (the reference is stored only as a hash, so the dashboard cannot show it again), BD-48 (new: which elections are "available"), BD-35.

**Next Phase:** Phase 12 — Maker-Checker (Two-Person Approval) Framework

---

## Phase 10

**Phase:** 10
**Name:** Membership Management

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration; nothing to apply to `eams`.

**Completed:**
- [x] Member list: general search (name, membership number, Registration Reference, mobile, email) and status filter only (C-05); Drafts never shown; officers see only assigned applications
- [x] Member profile: SRS §4.1 fields, membership periods, payments and receipts (`payments.view`), card panel, status history
- [x] Suspend (reason required) / reactivate: status history, audit; the QR stops and resumes verifying at once
- [x] Profile correction by administrators (`members.edit`): reason required, old / new values audited, required fields cannot be emptied, mobile / email / status / numbers cannot be changed
- [x] Renewal: payment bound to the membership period and plan, new period, card reissued, receipt; free renewal when the fee is zero
- [x] Expiry job `eams:memberships:expire` with grace days
- [x] Excel import: template, dry run with row errors, all-or-nothing, queued, audited
- [x] Export to Excel / CSV / PDF: scoped, audited, formula-safe, queued when large

**Built but OFF until decided (config only, no code change needed):**
- Renewal — needs both window limits (`EAMS_RENEWAL_OPENS_DAYS_BEFORE`, `EAMS_RENEWAL_CLOSES_DAYS_AFTER`), BD-05.
- Expiry job — needs the switch and grace days (`EAMS_MEMBERSHIP_EXPIRY_*`), BD-05 / C-12.
- Member self-editing — no field allowed (`eams.membership.self_editable_fields`), BD-07; the member's edit screen belongs to Phase 11.

**Limits (interim):**
- Imported members are Pending Verification and **cannot be approved** (no documents, consent or fee are imported) until BD-08 is decided.
- PDF export is English only and refused when any row contains Hindi (C-08); Excel and CSV contain Hindi.

**Roadmap tests:** Search, profile view, suspend / reactivate, correction with audit — `MemberManagementTest`; renewal payment, expiry job — `MembershipRenewalTest`; import valid / invalid / duplicate — `MemberImportTest`; PDF / Excel export, export permission — `MemberExportTest`.

**Tests:** full suite **546 passed, 13,182 assertions, 0 failed**; `pint --test` passes. 31 protections were broken on purpose in a throw-away copy; all were caught.

**Files:** `app/Http/Controllers/Admin/Member{,Export,Import}Controller.php`, `app/Http/Controllers/Member/RenewalController.php`, `app/Services/Membership/{MemberManagementService,MemberProfileWriter,RenewalService,MembershipExpiryService,MemberImporter,MemberExportService}.php`, `app/Services/Payments/Handlers/RenewalFeeHandler.php`, `app/Support/{SpreadsheetSafe,Members/MemberDirectory,Spreadsheet/LimitedReadFilter}.php`, `app/Exports/*`, `app/Jobs/{ExportMembers,ImportMembers}.php`, `app/Console/Commands/{ExpireMemberships,PruneMemberFiles}Command.php`, `resources/views/admin/members/*`, `resources/views/member/renewal/*`, `lang/{en,hi}/members.php`.

**Issues:**
- Screens not checked in a browser; renewal not run against Razorpay's test mode; import and export files not opened in Microsoft Excel (read back with PhpSpreadsheet).
- Large exports, imports and emails need a queue worker (`php artisan queue:work`); cleanup of temporary files needs the scheduler.

**Open Business Decisions:** BD-05, BD-07, BD-08, BD-47 (new), C-05, C-08, C-12; BD-11 (renewal money that could not be applied is only flagged for a refund).

**Next Phase:** Phase 11 — Member Dashboard

---

## Phase 9

**Phase:** 9
**Name:** Digital Membership Card & QR Verification

**Status:** NEEDS_REVIEW (2026-11-30) — built and tested on `eams_testing`; **one roadmap item is open: Hindi in the card PDF**, which waits for decision C-08. No migration; `eams` unchanged (read-only snapshot identical; 0 pending migrations).

**Completed:**
- [x] Card issued on approval, only for Approved members, one active card per member
- [x] The eight SRS §5.1 contents (logo is a placeholder until S-01)
- [x] QR → public URL with a 256-bit random token; live status; permitted fields only (BD-09); noindex; rate-limited; no lookup by number (BD-46)
- [x] Regenerate / revoke (audited); replaced or revoked cards show nothing about the member
- [x] Web card in Hindi and English, printable; PDF download for English-only cards
- [ ] **Hindi PDF — open (C-08).** Owner asked 2026-11-30, answered "no preference"; no engine was added. mPDF is GPL-2.0-only, which the Phase 1 recommendation had not mentioned.
- [ ] Regeneration after renewal / profile correction: the card always shows current data; renewal and correction themselves are Phase 10.

**Roadmap tests:** Card on approval, all required fields, not for non-approved, QR resolves to the right member, only permitted fields, suspended / expired shown, invalid token, rate limiting — `MembershipCardTest`. Hindi rendering — web card only.

**Tests:** full suite **475 passed, 11,928 assertions, 0 failed**; `pint --test` passes. New: `MembershipCardTest` (15). Four protections were broken on purpose, one at a time; each was caught. The QR image was decoded with an independent reader (exact URL); the PDF was rendered and looked at.

**Issues:**
- QR not scanned with a phone; web screens not checked in a browser.
- Suspend / expire actions arrive in Phase 10 (status set directly in tests).
- Approved members are reachable for card actions only through their application page until the member list (Phase 10).

**Open Business Decisions:** C-08 (engine + licence), BD-09, BD-46 (new), S-01 logo, BD-05 / C-12 (what happens after the last valid day).

**Next Phase:** Phase 10 — Membership Management

---

## Phase 8

**Phase:** 8
**Name:** Membership Verification & Approval

**Status:** COMPLETED (2026-11-30) on `eams_testing`. No migration; `eams` unchanged (read-only snapshot identical to post-Phase-5; 0 pending migrations).

**Completed (roadmap checklist):**
- [x] Verification queue (Submitted / Pending Verification); officers see only assigned applications
- [x] Assign applications to Verification Officers (Super Admin only — BD-43)
- [x] View application and documents (authorized, audited; never a Draft)
- [x] Approve: Membership ID → membership period (plan snapshot, start, expiry) → notification → audit. Digital ID card: Phase 9
- [x] Reject with reason (C-16)
- [x] Membership decision notification: Email; WhatsApp only with consent, template and a real driver (BD-34)
- [x] Not invented: no automatic approval, no "request correction", no reopening

**Roadmap tests:** Approve, Reject with reason, Unassigned officer blocked, Unauthorized role blocked, Document access restricted, Notification queued, Status history, Audit log — `VerificationTest`. Membership ID unique under concurrent approvals — `ConcurrentApprovalTest` (real parallel processes; checked that it fails against a naive counter).

**Defects found in earlier phases and fixed here:**
- Phase 7 fee bypass (payment not bound to its plan) — `PaymentPlanBindingTest`.
- Phase 7 counter deadlock on first concurrent use (receipt numbers) — `Sequence` is now one atomic upsert; consuming transactions retry on deadlock.
- Phase 7 messages claimed "no money was taken" / promised refunds; payment notices used the Website channel, which SRS §13 does not list for payments.
- Phase 6 documentation overstated image checks: only profile photos are fully decoded (SECURITY §9c corrected). Administrators could open Draft applicants' documents — now refused.

**Tests:** full suite **460 passed, 11,563 assertions, 0 failed**; `pint --test` passes. New (18): `VerificationTest` (13), `ConcurrentApprovalTest` (1), `PaymentPlanBindingTest` (4).

**Issues:**
- Email is the only working decision channel until a WhatsApp provider exists.
- A partly refunded fee also blocks approval (interim).
- Online payment still not run against Razorpay itself; screens not checked in a browser.

**Open Business Decisions:** BD-45 (new: start / expiry dates), BD-04, BD-06 (§C proposal "admin can reopen" is not built), BD-43, C-05, C-12, C-16, C-21.

**Documentation:** `SECURITY.md` §9c–9e, `DATABASE.md`, `RBAC.md`, `SRS_CLARIFICATIONS.md`, `REQUIREMENTS_TRACEABILITY.md`, `CHANGELOG.md`, `.env.example`.

**Next Phase:** Phase 9 — Digital Membership Card & QR Verification

---

## Phase 7

> **Correction (2026-11-30):** this phase was reported complete with a fee bypass, a counter deadlock and wrong payment messages / channel. All fixed in Phase 8 — see there.

**Phase:** 7
**Name:** Membership Payment System

**Status:** COMPLETED (2026-11-29) on `eams_testing`. No migration — the Phase 2 payment tables already have every column and constraint needed — so nothing has to be applied to `eams` (read-only snapshot identical; 0 pending migrations). Online payment stays **off** until `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` are configured.

**Completed (roadmap checklist):**
- [x] Purposes: registration fee (in use), renewal fee and nomination fee (supported by the service; domain handlers in Phases 10 and 14)
- [x] `PaymentGatewayInterface` → `RazorpayGateway` (T-04: HTTP client + own HMAC, no SDK)
- [x] Flow: payable → server-side amount → `payment_transactions` (created) → Razorpay order → checkout → callback signature → webhook signature → gateway verification (captured, amount + currency) → Paid (idempotent) → domain update (application submitted) → automatic receipt → notification
- [x] Payment creation, verification, signature and webhook verification
- [x] Idempotency (event id, unique gateway ids, row locks); duplicate protection (one open order per payable; extra / late captures flagged for refund review)
- [x] Failed payment handling and retry; order expiry; reconciliation job (scheduled every 15 minutes)
- [x] Refund records (BD-11: recorded only); automatic receipts (PDF); payment status, history and report
- [x] Never paid from the frontend alone; never a client amount; no fake success anywhere (tests fake only HTTP; production refuses test keys)
- [x] Nothing invented: no fee amounts, tax, convenience fee, refund eligibility or execution, settlement policy; receipt format interim

**Roadmap tests:**
- [x] Successful payment — `RegistrationPaymentTest`
- [x] Failed payment — `RegistrationPaymentTest`, `WebhookAndReconciliationTest`
- [x] Duplicate webhook — `WebhookAndReconciliationTest`
- [x] Invalid callback signature — `RegistrationPaymentTest`, `RazorpayGatewayTest`
- [x] Invalid webhook signature — `WebhookAndReconciliationTest`, `RazorpayGatewayTest`
- [x] Amount tampering — `RegistrationPaymentTest`
- [x] Payment timeout — `WebhookAndReconciliationTest`
- [x] Late capture after timeout — `WebhookAndReconciliationTest`
- [x] Refund record — `RefundReceiptAndAdminTest`
- [x] Reconciliation — `WebhookAndReconciliationTest`, `RefundReceiptAndAdminTest`
- [x] Receipt generation — `RefundReceiptAndAdminTest`

**Database:**
- No schema change. Uses `payment_transactions` (open-order unique key from Phase 2), `payment_webhooks`, `payment_receipts`, `payment_refunds`, `membership_payments`, `id_sequences`.

**Backend:**
- `App\Services\Payments\{PaymentService, ReceiptService, RefundService, PaymentDenied}`, `Gateway\{PaymentGatewayInterface, RazorpayGateway, GatewayOrder, GatewayPayment, GatewayUnavailable}`, `Handlers\{PaymentPurposeHandler, RegistrationFeeHandler}`; notifications `PaymentSucceeded`, `PaymentFailed`; command `eams:payments:reconcile`; `App\Support\{RandomCode, Sequence}`; `ProductionGuard` rule for test keys.

**API:**
- `POST /api/webhooks/razorpay` (gateway only; `docs/API.md`). No member payment API yet (Phase 25).

**Frontend:**
- Member: pay button on the application review, checkout page (provider widget loaded on demand), payments history, online receipt + PDF. Admin: Payments list (filters, needs review), detail (flags, gateway events, refunds, re-check, receipt), report.

**Localization:**
- `lang/{en,hi}/payments.php` (new). Receipt PDF English-only (C-08).

**Tests:**
- Full suite: **442 passed, 11,171 assertions, 0 failed** on `eams_testing`; `pint --test` passes.
- New (38): `Feature/Payments/RegistrationPaymentTest` (11), `WebhookAndReconciliationTest` (12), `RefundReceiptAndAdminTest` (8), `Unit/Payments/RazorpayGatewayTest` (7); `ProductionGuardTest` extended. They run the real `RazorpayGateway` against faked HTTP (`Http::preventStrayRequests`).
- First runs: 2 test-code fixes (a helper named `callback()` clashed with PHPUnit; an enum compared with a string). No product code changed by the tests.

**Issues:**
- Not tested against Razorpay's live test environment (no keys in this workspace); the flow follows Razorpay's documented Orders / Payments API and signatures. Do one end-to-end test-mode payment before go-live.
- The scheduler must run for reconciliation (`php artisan schedule:work` locally; cron in deployment, Phase 37).
- Renewal and nomination fee handlers come with Phases 10 and 14; WhatsApp payment messages with Phase 20.
- Not checked visually in a browser this phase (screens covered by HTTP tests).

**Open Business Decisions:**
- BD-04 receipt format, BD-10 tax, BD-11 refunds, BD-12 settlement (interim behaviour in `SRS_CLARIFICATIONS.md` §E); payment provider account (Razorpay keys).

**Security:**
- `SECURITY.md` §9d.

**Documentation:**
- `SECURITY.md`, `DATABASE.md`, `API.md`, `SRS_CLARIFICATIONS.md`, `REQUIREMENTS_TRACEABILITY.md`, `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`, `README.md`, `.env.example`.

**Next Phase:**
- Phase 8
- Membership Verification & Approval

---

## Phase 6

**Phase:** 6
**Name:** Member Registration

**Status:** COMPLETED (2026-11-29) on `eams_testing`. No migration in this phase — the Phase 2 schema already holds the fifteen fields — so nothing needs to be applied to `eams` (read-only snapshot identical to the post-Phase-5 snapshot; 0 pending migrations).

**Completed (roadmap checklist):**
- [x] Registration form with exactly the fifteen SRS §4.1 fields (mobile and email = the account's verified, unique values; no extra profile fields; consent stays on the account form, C-15)
- [x] Workflow (C-13): account + OTP (Phase 3) → personal information → documents → plan → payment gate (Phase 7 takes payments) → review → submit → Registration Reference → status Submitted (Pending Verification in Phase 8)
- [x] Exactly the seven SRS §4.3 statuses; proposed transitions in config; every transition (and the Draft's creation) in `membership_status_history`
- [x] Save as Draft and resume
- [x] Unique, non-guessable Registration Reference (CSPRNG, unique index)
- [x] Server-side validation of every field, bilingual messages
- [x] File type (sniffed), size and dimension validation, limits configurable
- [x] Application preview before submit
- [x] Private disk with random file names; MIME sniffing, not extension trust; identity proof only for the owner and authorized verification roles via authorized streaming (audited)
- [x] Rate limiting, CSRF, duplicate mobile / email / application protection
- [x] Nothing invented: no minimum age, mandatory experience, eligibility or re-application rule

**Roadmap tests:**
- [x] Registration with all 15 fields — `ApplicationFlowTest`
- [x] Validation of each field — `ApplicationValidationTest`
- [x] Draft save and resume — `ApplicationFlowTest`
- [x] Document upload — `ApplicationDocumentTest`
- [x] Invalid file rejected — `ApplicationDocumentTest`
- [x] Zero-fee plan submission — `ApplicationFlowTest`
- [x] Paid plan blocked until payment confirmed — `ApplicationFlowTest`
- [x] Registration Reference unique — `MembershipRulesTest`, `ApplicationFlowTest`
- [x] Duplicate registration blocked — `ApplicationFlowTest`
- [x] Private document access — `ApplicationDocumentTest`

**Database:**
- No schema change. Uses `members`, `member_addresses`, `member_documents`, `file_uploads`, `membership_status_history`, `payment_transactions` (read-only gate).

**Backend:**
- `App\Services\Membership\{MembershipApplicationService, ApplicationChecklist, MembershipStatusMachine, RegistrationPayment, ApplicationDenied, InvalidMembershipTransition}`; `App\Services\Files\{PrivateFileStore, UploadRejected}`; `App\Support\RegistrationReference`; `App\Support\Images\JpegOrientation`; `App\Rules\PersonName`; `MemberPolicy::viewDocuments`; `Member::{registrationPayments, isDraft, currentDocument}`; rate limiter `uploads`.

**API:**
- None this phase (mobile application endpoints are consolidated in Phase 25).

**Frontend:**
- Member area: application overview, personal information, documents, plan, review / submit; member menu entry; dashboard status card. Admin: document streaming route for verifiers (screens in Phase 8).

**Localization:**
- `lang/{en,hi}/membership.php` (new), `validation.person_name`.

**Tests:**
- Full suite: **404 passed, 10,550 assertions, 0 failed** on `eams_testing`; `pint --test` passes.
- New (37): `Unit/Membership/MembershipRulesTest` (5), `Feature/Membership/ApplicationFlowTest` (15), `ApplicationValidationTest` (7), `ApplicationDocumentTest` (10).
- First runs: 2 test corrections (two expectations contradicted input normalization; one loop tripped the upload rate limit — now covered by its own test). One harness detail: Laravel's fake uploads report their MIME type from the file name, so the content-sniffing rejection in `PrivateFileStore` is what catches disguised files in tests (real uploads are also sniffed by the form request).

**Issues:**
- Online payment of the registration fee is Phase 7: until then only zero-fee plans can be submitted.
- Mobile numbers stay unverified while OTPs go by email (BD-34); submission is allowed by default (switch `EAMS_REQUIRE_VERIFIED_MOBILE`).
- Not checked visually in a browser this phase (screens covered by HTTP tests).
- Notifications on submission (SRS §13) arrive with Phase 20.

**Open Business Decisions:**
- C-01 / BD-34, C-02, C-13, C-17, C-23, C-24, BD-02, BD-04, BD-06 (interim behaviour in `SRS_CLARIFICATIONS.md` §E); roadmap's proposed status transitions (confirm).

**Security:**
- `SECURITY.md` §9c.

**Documentation:**
- `SECURITY.md`, `DATABASE.md`, `SRS_CLARIFICATIONS.md`, `REQUIREMENTS_TRACEABILITY.md`, `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`, `.env.example`.

**Next Phase:**
- Phase 7
- Membership Payment System

---

## Phase 5

**Phase:** 5
**Name:** Master Data, Location Master & Membership Plans

**Status:** COMPLETED (2026-11-29) — verified on `eams_testing` (during development `eams` stayed identical to the post-Phase-4 snapshot), then applied to `eams` on the owner's approval.

**Applied to `eams` (2026-11-29):**
- Backup first: `storage/app/local/backups/eams-before-phase5-20261129-222728.sql` (68 tables, sha256 `6b81c193…051810`).
- `php artisan migrate`: `2026_11_29_230100_add_integrity_rules_to_locations_table`, batch 5 → 23 ran, 0 pending.
- Verified: only the `locations` definition changed (stored generated `name_key`, unique index `locations_unique_name_per_parent`, CHECKs `locations_level_valid`, `locations_parent_matches_level`, `locations_pin_code_format`; still 0 rows) and `migrations` gained 1 row; the previous 22 migration rows and the other 66 tables are identical. Nothing seeded: 0 membership plans, 0 locations.
- Rollback if ever needed: `php artisan migrate:rollback --batch=5` (tested by `MigrationRollbackTest`) or restore the backup.

**Completed (roadmap checklist):**
- [x] Location Master — address reference only (C-02): state → district → PIN code; admin CRUD; bulk import (CSV, web + console); not used for permissions, election scope or reports (tested: only `member_addresses` references it)
- [x] Data source = business decision → nothing seeded (BD-44)
- [x] Dropdown masters (Gender, Education Qualification, Profession, Designation) with English / Hindi labels; placeholders stay flagged until confirmed (BD-41)
- [x] Inactive values hidden from forms but preserved on old records (`MasterOption::optionsFor()`); values in use cannot be deleted
- [x] Membership plans: names (en / hi), registration fee, annual / renewal fee, validity (optional, C-12), description, active / inactive
- [x] Fee may be zero; no amount hardcoded or seeded; no tax (BD-10)
- [x] Price snapshot: `MembershipPlan::snapshot()` for membership periods; `feeFor()` is the only source for payment amounts; plan code fixed after creation
- [x] Plan, master and location changes audited (old / new values)

**Roadmap tests:**
- [x] Master CRUD — `MasterOptionManagementTest`
- [x] Bilingual labels — `MasterOptionManagementTest`, `MembershipPlanTest`, `LocationMasterTest`
- [x] Inactive master handling — `MasterOptionManagementTest`
- [x] Location import — `LocationImportTest`
- [x] Plan CRUD — `MembershipPlanTest`
- [x] Zero-fee plan — `MembershipPlanTest`
- [x] Fee snapshot — `MembershipPlanTest`
- [x] Audit log — all four classes

**Database:**
- Migration `2026_11_29_230100_add_integrity_rules_to_locations_table`: unique state / district name per parent (case-insensitive, generated `name_key`), CHECK level, CHECK parent rule, CHECK PIN format.

**Backend:**
- Services `App\Services\ReferenceData\{MasterOptionService, LocationService, LocationImporter, MembershipPlanService}`; `App\Support\Money`; `App\Rules\SafeLabel`; console command `eams:import-locations`.
- Models: `MasterOption::{optionsFor, isInUse}`, `Location::{lookupPin, ancestry, label, levelUnder}`, `MembershipPlan::{feeFor, requiresPayment, snapshot, scopeSelectable, isInUse}`; factories for locations and master values.

**API:**
- None (admin panel is web-only; public lists for registration come with Phase 6).

**Frontend:**
- Admin: Masters (tabs per list), Location Master (breadcrumb browsing, search, import page with result / error list, template download), Membership plans (list with formatted fees, form). Delete buttons ask for confirmation.

**Localization:**
- `lang/{en,hi}/admin.php` (masters, locations, plans), `validation.safe_label`, `validation.money`.

**Tests:**
- Full suite: **367 passed, 5,861 assertions, 0 failed** on `eams_testing`; `pint --test` passes.
- New (48): `Unit/Support/MoneyTest` (5), `Feature/Admin/MasterOptionManagementTest` (10), `LocationMasterTest` (10), `LocationImportTest` (12), `MembershipPlanTest` (11); `AdminMenuTest` extended to the new menus.
- First run: 1 failure that exposed a real defect — audit entries keyed `code` were redacted (the key is on the OTP redaction list). Fixed by renaming the audit keys (`option_code`, `plan_code`, `location_code`) and asserting them for all three modules.

**Issues:**
- `.xlsx` import is not supported yet (CSV only); Laravel Excel arrives with member import (Phase 10).
- Not checked visually in a browser this phase (screens covered by HTTP tests).

**Open Business Decisions:**
- BD-44 location data source (new); BD-03 plans and fees, C-12 / BD-05 validity and expiry, BD-10 tax, BD-41 dropdown values, C-24 designation "Other", C-02 unknown-PIN handling (Phase 6).

**Security:**
- `SECURITY.md` §9b.

**Documentation:**
- `DATABASE.md` (rules, financial fields, Location Master import, migrations), `SECURITY.md`, `SRS_CLARIFICATIONS.md`, `REQUIREMENTS_TRACEABILITY.md`, `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`.

**Next Phase:**
- Phase 6
- Member Registration

---

## Phase 4

**Phase:** 4
**Name:** RBAC, Central Administration & Audit Foundation

**Status:** COMPLETED (2026-11-29) — verified on `eams_testing` (during development `eams` stayed identical to the post-Phase-3 snapshot), then applied to `eams` on the owner's approval.

**Applied to `eams` (2026-11-29):**
- Backup first: `storage/app/local/backups/eams-before-phase4-20261129-215207.sql` (68 tables, sha256 `a8294a7e…3c7979`).
- `php artisan migrate`: `2026_11_29_220100_apply_proposed_default_role_grants`, batch 4 → 22 ran, 0 pending. Data only, no schema change.
- Verified: only `role_permissions` (55 → 81 rows: Election Officer 19, Verification Officer 7, both exactly the proposed defaults; Super Admin's 55 untouched) and `migrations` (+1 row) changed; both table definitions, the previous 21 migration rows and the other 66 tables are identical. Member / Candidate hold 0 permissions; still no users (`SUPER_ADMIN_*` not set).
- Undo if ever needed: remove the grants on *Roles & permissions* or restore the backup (`down()` is a deliberate no-op, so `migrate:rollback` would not remove them).

**Completed (roadmap checklist):**
- [x] Five SRS roles only; no National / State / District / Block admin level (T-01 custom tables `roles`, `permissions`, `role_permissions`)
- [x] 55 roadmap permissions; proposed default grants editable by Super Admin (BD-42, C-06, C-21)
- [x] `admin_assignments`: Election Officer ↔ election, Verification Officer ↔ task — manual assignment (BD-43); revocation keeps the row
- [x] Policies enforce permission **and** assignment, guard-independent (web + API)
- [x] Administrator management (Super Admin): create, edit, assign role, deactivate, reactivate, reset MFA
- [x] Last active Super Admin protected (row-locked); no self role change / self deactivation
- [x] Privilege-escalation guards on role editing
- [x] `AuditLogger` → `admin_activity_logs` (append-only) + `election_audit_logs`; secrets redacted; hash chain Phase 26
- [x] Settings module skeleton (Super Admin, read-only)
- [x] `docs/RBAC.md` (role × permission matrix)

**Roadmap tests:**
- [x] Each role sees only permitted menus and routes — `AdminMenuTest`
- [x] Election Officer blocked from unassigned election (web + API) — `ElectionOfficerScopeTest`
- [x] Verification Officer blocked from unassigned tasks — `VerificationOfficerScopeTest`
- [x] Member cannot access admin routes — `AdminMenuTest`
- [x] Privilege escalation through role editing blocked — `RoleManagementTest`
- [x] Last Super Admin protected — `AdminUserManagementTest`
- [x] Audit log created for role / permission / assignment changes — `RoleManagementTest`, `ElectionOfficerAssignmentTest`, `AuditLoggerTest`

**Database:**
- Data migration `2026_11_29_220100_apply_proposed_default_role_grants` (empty officer roles only). No schema change.

**Backend:**
- `Gate::before` permission resolution; `User::{hasRole, isSuperAdmin, hasPermission, permissionSlugs, flushPermissionCache}`; `App\Support\Rbac\PermissionCatalog`.
- Policies: `ElectionPolicy`, `MemberPolicy`, `NominationPolicy`.
- Services: `AssignmentService`, `AdminUserService`, `RoleService`, `AuditLogger`, `AdminActionDenied`.
- Controllers / requests: `Admin\{AdminUserController, RoleController, ElectionController, ElectionOfficerController, SettingsController}`; `AdminUserRequest`, `RolePermissionsRequest`, `AssignElectionOfficerRequest`, `ReasonRequest`.
- Password reset sends administrators to `/admin/login`.

**API:**
- No new endpoints (the admin panel is web-only). Policies apply unchanged to future API routes (tested with a Sanctum probe route).

**Frontend:**
- Admin: Administrators (list / add / edit / deactivate / reactivate / reset sign-in verification), Roles & permissions (grouped checkboxes, read-only for Super Admin and member roles), Elections (scoped list, detail, assign / revoke officers), Settings; permission-filtered sidebar; "Forgot password?" on the admin sign-in page.

**Localization:**
- `lang/{en,hi}/admin.php`, `lang/{en,hi}/rbac.php` (every role, group and permission label in both languages — tested).

**Tests:**
- Full suite: **319 passed, 5,045 assertions, 0 failed** on `eams_testing`; `pint --test` passes.
- New (70): `Unit/Rbac/PermissionCatalogTest` (5), `Feature/Admin/RbacTest` (6), `AdminMenuTest` (5), `ElectionOfficerScopeTest` (8), `VerificationOfficerScopeTest` (9), `AdminUserManagementTest` (12), `RoleManagementTest` (10), `ElectionOfficerAssignmentTest` (6), `Feature/Audit/AuditLoggerTest` (5), `Feature/Database/DefaultGrantMigrationTest` (3), `SeederTest` (+1, expectation updated for officer defaults).
- First run: 1 failure — the test compared JSON key order, which the MySQL JSON type does not keep (test fixed; code unchanged).

**Issues:**
- Verification-task assignment has a service but no screen yet — the queues arrive in Phase 8 (members) and Phase 15 (nominations).
- Not checked visually in a browser this phase (screens covered by HTTP tests).
- Audit rows are append-only at the application level only; database-level protection and the hash chain come in Phase 26.

**Open Business Decisions:**
- BD-42 officer default grants, BD-43 task distribution (new); C-06, C-07, C-21, C-22, BD-27, BD-33 (see `SRS_CLARIFICATIONS.md` §E).

**Security:**
- `SECURITY.md` §9a; `RBAC.md` §2 and §4.

**Documentation:**
- `RBAC.md` (new), `SECURITY.md`, `DATABASE.md`, `SRS_CLARIFICATIONS.md`, `REQUIREMENTS_TRACEABILITY.md`, `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`, `README.md`.

**Next Phase:**
- Phase 5
- Master Data, Location Master & Membership Plans

---

## Phase 3

**Phase:** 3
**Name:** Authentication & OTP

**Status:** COMPLETED (2026-11-29) — verified on `eams_testing`, then applied to `eams` on the owner's approval.

**Applied to `eams` (2026-11-29):**
- Backup first: `storage/app/local/backups/eams-before-phase3-20261129-175416.sql` (68 tables, sha256 `b230f24d…41cf26`).
- `php artisan migrate`: `2026_11_29_210100_add_auth_columns_to_users_table`, batch 3 → 21 ran, 0 pending.
- Verified: only `users` changed definition (`terms_accepted_at`, `password_changed_at`, both nullable; data unchanged) and `migrations` gained 1 row; the previous 20 migration rows and all other 66 tables are identical.
- Rollback if ever needed: `php artisan migrate:rollback --batch=3` or restore the backup.

**Completed (roadmap checklist):**
- [x] Account creation (C-13): name, mobile, email, password → mobile OTP → account; nothing stored before OTP
- [x] Mobile OTP verification (C-01): WhatsApp (consent + real driver) → Email fallback; mobile verified only via WhatsApp
- [x] Login with mobile or email + password (C-20); logout; remember me (members only)
- [x] Forgot / reset password by OTP, generic responses
- [x] Session management: regeneration on login, invalidation on password change (DB sessions, remember token, API tokens, `auth.session`)
- [x] Separate admin login `/admin/login` + **mandatory MFA** on every login (OTP, BD-33 interim); separate `admin` guard; no admin remember-me
- [x] Reusable step-up OTP service bound to scope (voting, Phase 18)
- [x] `login_logs`: success, failure (+reason), lockout, logout, MFA events, registration, password reset — IP and user agent; identifier as HMAC
- [x] OTP rules: 6 digits, HMAC-stored, single use, 5-min expiry, 5 attempts (committed), 60-s cooldown, daily caps per destination and IP, purpose + context binding, never logged/returned, no bypass, fake channel local/testing only
- [x] Duplicate email/mobile protection, password policy (10–128, letters + digits), rate limits, lockout (10 failures / 15 min), generic errors, timing equalisation
- [x] API: `/api/v1/auth/{register, send-otp, verify-otp, login, logout, forgot-password, reset-password}`

**Database:**
- `users.terms_accepted_at`, `users.password_changed_at` (migration `2026_11_29_210100`).

**Backend:**
- `App\Services\Otp\*` (OtpService, channel manager, WhatsApp / Email / Fake channels, recipient, result, exception); `App\Services\Auth\*` (PasswordAuthenticator, AccountRegistrationService, PasswordResetService, AdminMfaService, StepUpVerificationService, SessionInvalidator, LoginLogger); `App\Support\{PhoneNumber, Hmac, LoginIdentifier}`; `App\Enums\OtpPurpose`; `App\Mail\OtpMail`; `EnsureAccountAudience` middleware (`account:member|admin`); `admin` guard; rate limiters; `ProductionGuard` forbids fake OTP channel.

**API:**
- 7 auth endpoints (see `docs/API.md`).

**Frontend:**
- Register, verify OTP, login, forgot password, reset password, admin login, admin MFA, member and admin landing pages; public header shows Member area / Logout when signed in.

**Localization:**
- `lang/{en,hi}/auth.php` (extended), `lang/{en,hi}/otp.php` (new), `api.auth.*`, validation attributes.

**Tests:**
- Full suite: **249 passed, 3,881 assertions, 0 failed**.
- New: `OtpServiceTest` (14), `RegistrationTest` (11), `LoginTest` (12), `PasswordResetTest` (7), `AdminAuthTest` (11), `Api/AuthApiTest` (8), `Unit/Support/PhoneNumberTest`, ProductionGuard fake-OTP cases.
- First run: 2 failures from a factory that didn't mirror a full DB row under strict mode (fixed in `UserFactory`); rollback test made independent of the migration count.

**Issues:**
- WhatsApp provider (BD-34) not configured → OTPs go by Email → members' mobiles remain unverified until a BSP is set up.
- Not checked visually in a browser this phase (pages are covered by HTTP tests).

**Open Business Decisions:**
- C-01, C-15, C-18, C-20, C-22, BD-33, BD-34 (implemented as interim — `SRS_CLARIFICATIONS.md` §E); registration wording trade-off (SECURITY.md §10).

**Security:**
- See `docs/SECURITY.md` §1–§10.

**Documentation:**
- `SECURITY.md` (new), `API.md` (new), `SRS_CLARIFICATIONS.md` (§E), `DEVELOPMENT_STATUS.md`, `CHANGELOG.md`, `REQUIREMENTS_TRACEABILITY.md`.

**Next Phase:**
- Phase 4
- RBAC, Central Administration & Audit Foundation

---

## Phase 2

**Phase:** 2
**Name:** Database Architecture

**Status:** COMPLETED (2026-11-29) — verified on `eams_testing`, then applied to `eams` on the owner's approval.

**Applied to `eams` (2026-11-29):**
- Backup first: `storage/app/local/backups/eams-before-phase2-20261129-172253.sql` (mysqldump, git-ignored, sha256 `6c78e4a5…9a5024`).
- `php artisan migrate`: 15 migrations, batch 2, all DONE → 68 tables, 20 migrations ran, 0 pending.
- `php artisan db:seed`: 5 roles, 55 permissions (all granted to Super Admin, none to other roles), level `national`, 3 positions, 6 support categories, 9 placeholder master options. `SuperAdminSeeder` skipped (`SUPER_ADMIN_EMAIL` not set).
- Verified: of the 11 pre-existing tables, only `users` changed definition (new columns, data unchanged — 0 rows) and `migrations` gained 15 rows; the original 5 migration rows and the other 9 tables are identical.
- Rollback if ever needed: `php artisan migrate:rollback --batch=2` (tested by `MigrationRollbackTest`) or restore the backup.

**Completed:**
- All 38 SRS §18 tables + 29 supporting tables (68 including `migrations`), in 15 new migrations; Phase 1 migrations left untouched (already applied to `eams`).
- Ballot separation: `ballot_records` has exactly five columns, a random UUIDv4 key (`App\Support\Ballot\BallotId`), no timestamps, FKs only to ballot-side tables, and nothing references it.
- Database-enforced rules: one open payment order per payable, one frozen voter list per election, maker ≠ checker (`CHECK`), composite FKs for post ↔ election, candidate ↔ post, option ↔ post.
- 56 Eloquent models with relationships, enum casts, guarded system models, append-only guard (`AppendOnly` trait), immutable `BallotRecord`, enforced morph map.
- Factories: User (+ `withMobile`, `withRole`), Member, MembershipPlan, Election, Position, ElectionPosition, Nomination, Candidate, FileUpload.
- Seeders (idempotent, never overwrite): 5 roles, 55 permissions (Super Admin = all), National level, 3 SRS positions, 6 support categories, placeholder masters (BD-41), Super Admin from `SUPER_ADMIN_*` env.
- Removed the skeleton's "Test User" seeder with hardcoded password.

**Database:**
- See `docs/DATABASE.md` (tables, relationships, constraints, money, ballot separation, lifecycle).

**Backend:**
- `config/rbac.php`; `App\Models\*`; `App\Support\MorphMap`; `App\Support\Ballot\BallotId`; `App\Models\Concerns\{AppendOnly, HasBilingualAttributes}`; `User` gains role / member relations and `routeNotificationForWhatsapp()`.

**API:**
- None.

**Frontend:**
- None.

**Localization:**
- `lang/{en,hi}/rbac.php` (role labels).

**Tests:**
- Full suite on `eams_testing`: **175 passed, 3,225 assertions, 0 failed**.
- New: `SchemaTest`, `BallotSchemaTest`, `IntegrityConstraintsTest`, `AppendOnlyTest`, `SeederTest`, `RelationshipsTest`, `MigrationRollbackTest`, `Unit/Ballot/BallotIdTest`.
- First run: 2 test-side failures fixed (a comment-matching assertion made code-based; an unordered `first()` made explicit). No application defects.
- `eams` verified identical to its pre-Phase-2 snapshot.

**Issues:**
- No Super Admin account yet: set `SUPER_ADMIN_*` in `.env`, run `php artisan db:seed --class=SuperAdminSeeder`, then remove `SUPER_ADMIN_PASSWORD` from `.env`.
- `eams` schema default collation still `utf8mb4_0900_ai_ci`; all 68 tables are `utf8mb4_unicode_ci` (Laravel sets it explicitly). Optional `ALTER DATABASE` by the machine owner.
- Model events don't cover query-builder bulk updates; DB-level append-only protection is Phase 26.

**Open Business Decisions:**
- BD-41 (new): real dropdown values. BD-04 ID formats, BD-03 plans/fees, BD-31 retention remain open.

**Security:**
- No identity link to ballots (schema + model tests); guarded mass assignment on system models; no hardcoded credentials; Super Admin password validated and never echoed or reset by re-seeding.

**Documentation:**
- `DATABASE.md` (new); `SRS_CLARIFICATIONS.md` (BD-41); `DEVELOPMENT_STATUS.md`; `CHANGELOG.md`; `REQUIREMENTS_TRACEABILITY.md`.

**Next Phase:**
- Phase 3
- Authentication & OTP

---

## Phase 1

**Phase:** 1
**Name:** Project Foundation

**Status:** COMPLETED (2026-11-29)

**Completed:**
- Toolchain: PHP 8.4.28 (winget, user scope), Composer 2.11.3 (checksum-verified), Git 2.56.1.
- Laravel 12 (framework 12.74.0) skeleton; Tailwind removed in favour of Bootstrap 5 (SRS §21).
- MySQL: connection utf8mb4 / utf8mb4_unicode_ci, InnoDB, session time zone UTC. Databases `eams` and `eams_testing` created manually by the machine owner; `eams_app@localhost` has ALL on both schemas only.
- Queue (database driver) + failed jobs (`database-uuids`).
- Storage disks `public` / `private` / `local`; private disk never served.
- Mail `log` driver locally (separate `mail_local` channel).
- Notification channel abstraction: Email (`mail`), WhatsApp (`WhatsAppChannel` + driver interface, `log`/`fake` drivers), Website (`database`, `notifications` table).
- Sanctum token-only API under `/api/v1` (7-day tokens, prefix `eams_`, `throttle:api`).
- Logging channels `app`, `payment`, `security`, `election`, with redaction of passwords, OTPs, tokens and ballot selections.
- Error handling: API envelope without internals; standalone bilingual web error pages.
- `.env.example` lists every key; no secrets.
- Layouts `public`, `member`, `admin`, `pdf`; locale switcher; per-user language preference.
- Timezone: UTC storage, Asia/Kolkata display (`DateTimeDisplay`).
- Hindi PDF spike (C-08): DomPDF cannot shape Devanagari; mPDF can (evidence in LOCALIZATION.md §5).
- Pint config + GitHub Actions CI workflow (not yet run: no Git remote).
- `ProductionGuard` fail-closed boot checks.
- Local DB scripts made non-destructive (no-op while `.env` connects; stale-file and password-change protection).
- Test-database guard in `tests/TestCase.php`: tests refuse to start unless the database name ends in `_testing`.

**Database:**
- Migrations: users (+ `locale`), password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs, personal_access_tokens, notifications.
- Applied to `eams` (batch 1, by the machine owner) and to `eams_testing` by the test suite.

**Backend:**
- `SetLocale` middleware, `LocaleController`, `HomeController`, `ApiResponse`, `ApiExceptionRenderer`, `ProductionGuard`, `Mask`, `Organization`, `DateTimeDisplay`, `PdfRenderer`/`DomPdfRenderer`, `eams:pdf-sample`.
- Enums: `MembershipStatus` (7, SRS §4.3), `NominationStatus` (6, SRS §9.3), `ElectionStatus` (proposed), `PaymentStatus` (technical), `TicketStatus` (proposed), `NotificationChannel` (no SMS).

**API:**
- `/api/v1` prefix and envelope; no endpoints yet (Phase 3+).

**Frontend:**
- Bootstrap 5.3.9, Bootstrap Icons 1.13, self-hosted Noto Sans + Noto Sans Devanagari; `npm run build` OK.

**Localization:**
- `lang/en` + `lang/hi`: api, auth, common, enums, errors, pagination, passwords, public, validation (full Hindi validation messages). Missing-key / placeholder test in place.

**Tests:**
- Full suite on MySQL `eams_testing`: **102 passed, 1,137 assertions, 0 failed** (run 2).
- Run 1 had 2 failures, both fixed:
  1. `SanctumFoundationTest` — wrong assertion (Sanctum token format is `{id}|{prefix}{secret}`); test corrected, app code unchanged.
  2. `DatabaseTest` — `eams_testing` schema default collation was `utf8mb4_0900_ai_ci` (MySQL default when created without `COLLATE`); set to `utf8mb4_unicode_ci` with `ALTER DATABASE` (schema default only; no data affected).
- `eams` verified unchanged before vs after the test runs: identical tables, row counts, `CHECKSUM TABLE`, table definitions and migrations log.
- Pint: passed.

**Issues:**
- `eams` schema default collation is `utf8mb4_0900_ai_ci`. All 11 existing tables are correctly `utf8mb4_unicode_ci` (Laravel sets it explicitly), so no data issue; align the schema default before Phase 2 (one `ALTER DATABASE` statement, machine owner's choice).
- C-08: no Hindi in PDFs until the engine decision.
- C-27: Laravel 12 security support ends 24 Feb 2027.
- No Git repository initialised yet; CI workflow cannot run until there is a remote.

**Open Business Decisions:**
- C-08 PDF engine (Owner); all items in `SRS_CLARIFICATIONS.md` remain AWAITING.

**Security:**
- No secrets in `.env.example`; DB password never printed by scripts or tests; logs redacted; private disk not served; production boot guard; DomPDF remote/PHP/JS disabled; locale redirect restricted to same origin; test-DB guard.

**Documentation:**
- `ARCHITECTURE.md`, `LOCALIZATION.md`, `CHANGELOG.md` (new); `README.md`, `SRS_CLARIFICATIONS.md`, `DEVELOPMENT_STATUS.md`, `CLAUDE.md` (updated).

**Next Phase:**
- Phase 2
- Database Architecture

---

## Phase 0

**Phase:** 0
**Name:** Project Audit & SRS Clarification

**Status:** NEEDS_REVIEW

**Completed:**
- Project directory inspected → empty → **greenfield** recorded.
- Development environment audited (PHP, Composer, Git missing; MySQL 8.0.41 and Node 20.15 present).
- SRS v1.0 read in full; extracted text saved to `docs/reference/SRS_v1.0_extracted.txt`; roadmap copied to `docs/reference/ROADMAP.txt`.
- Requirements traceability matrix: SRS section → requirement → phase → planned test.
- SRS ambiguities and contradictions recorded: C-01 … C-16 (roadmap) + C-17 … C-27 (found during audit).
- 40 undefined business rules recorded (BD-01 … BD-40) with interim handling and owners.
- SRS §27 sign-off items listed with owners (S-01 … S-07).
- 18 technical risks documented with mitigations.
- Recommended architecture, key technical decisions (T-01 … T-11), database plan and development sequence documented.

**Database:**
- None (design summary only; full design in Phase 2).

**Backend:**
- None.

**API:**
- None.

**Frontend:**
- None.

**Localization:**
- None.

**Tests:**
- None (documentation phase).

**Issues:**
- PHP 8.2+ and Composer not installed → Phase 1 blocked.
- Git not installed → no version control yet.
- Working copy is inside OneDrive (sync of `vendor/`, `node_modules/` and private test uploads) — T-10.
- Laravel 12 security support ends 24 Feb 2027 (C-27).
- SRS v1.0 is not signed off (§27 table blank).

**Open Business Decisions:**
- S-01 … S-07 SRS §27 sign-off items (Org Rep / Owner).
- C-01 … C-27 clarifications (see `SRS_CLARIFICATIONS.md` for owner per item).
- BD-01 … BD-40 undefined rules; BD-19 (voter eligibility values) already marked BLOCKED for Phase 16.
- T-01 … T-11 technical decisions (Owner).

**Security:**
- Ballot-secrecy leakage vectors catalogued (R-01), including Laravel 12 `HasUuids` (UUIDv7) and `HasVersion4Uuids` (ordered) being unsuitable for ballot IDs.

**Documentation:**
- `docs/PROJECT_AUDIT.md` (new)
- `docs/SRS_CLARIFICATIONS.md` (new)
- `docs/REQUIREMENTS_TRACEABILITY.md` (new)
- `docs/DEVELOPMENT_STATUS.md` (new)
- `docs/reference/SRS_v1.0_extracted.txt`, `docs/reference/ROADMAP.txt` (reference copies)

**Completion criteria (roadmap):**
- [x] Project completely audited (greenfield confirmed)
- [x] Requirements traceability matrix created
- [x] SRS contradictions documented (C-01 … C-16, plus C-17 … C-27)
- [x] Undefined business rules documented
- [x] Risks documented
- [ ] Architecture approved — **awaiting Project Owner**
- [x] SRS §27 sign-off items listed with owners
- [x] No major unknowns (all unknowns recorded as AWAITING/BLOCKED decisions)

**Next Phase:**
- Phase 1
- Project Foundation
