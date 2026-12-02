# SRS Clarifications & Open Business Decisions

| Item | Value |
|---|---|
| Source SRS | `Education_Association_Membership_Election_SRS.docx`, v1.0, status "Initial specification for review and development planning" |
| Extracted text | [reference/SRS_v1.0_extracted.txt](reference/SRS_v1.0_extracted.txt) |
| Roadmap | [reference/ROADMAP.txt](reference/ROADMAP.txt) |
| Created | 2026-11-29 (Phase 0) |
| Rule | Nothing in this file is resolved silently. Every item stays **AWAITING CONFIRMATION** until the named owner confirms it in writing. Until then, the "Interim build" column says exactly what the code does. |

**Status values:** `AWAITING CONFIRMATION` · `CONFIRMED` (record who/when) · `BLOCKED` (a phase cannot finish without it) · `WITHDRAWN`.

**Owners** are the three approval roles in SRS §27: **Org Rep** (Organization Representative), **Owner** (Project Owner), **Dev Lead** (Development Lead).

**How to confirm an item:** change its status, write the decision and the confirming person/date in the "Decision" line, and add a line to `CHANGELOG.md` when the code changes because of it.

---

## Section A — SRS §27 sign-off items (development baseline)

SRS §27 says the SRS becomes the development baseline only after these are confirmed. The §27 signature table in the SRS is blank, so **the SRS is not yet a signed baseline**. Development proceeds phase by phase on the interim interpretations below; anything that depends on an unconfirmed rule is built configurable or marked BLOCKED.

| ID | Item (SRS §27) | Owner | Blocks phases | Status |
|---|---|---|---|---|
| S-01 | Organization's real name (and logo/branding) | Org Rep | 9 (ID card), 21 (website), 20 (templates) | AWAITING CONFIRMATION |
| S-02 | Membership Rules (who may join, plans, fees, validity, renewal, expiry, re-application) | Org Rep | 5, 6, 8, 10 | AWAITING CONFIRMATION |
| S-03 | Election Bye-laws (positions, seats, candidate eligibility, withdrawal, uncontested posts, tie-breaking, cancellation) | Org Rep | 13, 14, 15, 19 | AWAITING CONFIRMATION |
| S-04 | Voter Eligibility (active membership, fee status, minimum duration, cut-off date, officials/candidates voting) | Org Rep | 16 | AWAITING CONFIRMATION |
| S-05 | Secret Ballot Requirements (confirmation reference behaviour, live tallies, "who voted" reports, retention) | Org Rep + Owner | 17, 18, 19, 24 | AWAITING CONFIRMATION |
| S-06 | Payment Policies (fees, GST, receipt vs invoice, refunds, settlement) | Org Rep | 7 | AWAITING CONFIRMATION |
| S-07 | Dispute Resolution Process (recount, challenge, voting extension after outage, result correction) | Org Rep | 19, 34 | AWAITING CONFIRMATION |

---

## Section B — SRS ambiguities and contradictions

### C-01 OTP channel
- **SRS ref:** §4.1 (Mobile Number — OTP Verification), §11.1 (OTP / Step-up), §20; closing note "Communication Channels".
- **Problem:** §4.1 requires mobile OTP, but the closing note says all communication goes only through WhatsApp and Email; SMS and voice calls are excluded. A "mobile OTP" therefore cannot be an SMS.
- **Proposed interpretation:** Mobile OTP is delivered by an approved WhatsApp **authentication template**. Email OTP is the fallback when WhatsApp delivery fails or the user has no WhatsApp on that number.
- **Open sub-question:** If WhatsApp fails and Email is used instead, is the mobile number still considered "verified"? (Proposed: **no** — the mobile number is verified only by a WhatsApp OTP; Email fallback verifies the email address and is recorded as such.)
- **Interim build:** `OtpService` with a channel driver interface (`WhatsAppOtpChannel`, `EmailOtpChannel`, `FakeOtpChannel` for local/testing only). Channel order is configuration, not code.
- **Impacted phases:** 3, 6, 18, 20.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-02 National-only scope vs Location / Area references
- **SRS ref:** §2.1 "Location Master", §8.3 "Geographical Scope", §11.1 "उसके क्षेत्र और पद के अनुसार Ballot" (ballot by area and post), §18 `locations` table, §22 "Location Master Management", §23 "Area Restriction Testing"; closing note "Project-Wide Administration Scope" (National only; no State/District/Block administration, membership, elections or reports).
- **Problem:** Several sections refer to locations/areas, while the closing note forbids any sub-national structure.
- **Proposed interpretation:**
  - Location Master = **address reference data only** (e.g. PIN code → State, District).
  - No admin hierarchy, no location-based permissions, no location-scoped elections, no location-based reports.
  - Election "Geographical Scope" is fixed to **National** and shown read-only.
  - "Ballot by area and post" = ballot by **post** only (area is always National).
  - "Area Restriction Testing" (§23) = **assignment restriction** testing: Election Officer → assigned elections only; Verification Officer → assigned tasks only.
- **Open sub-question:** How is the Location Master used in the 15-field form, which has no State/District field? (Proposed: the PIN Code is validated against the Location Master, and the derived State/District is shown read-only on the profile. No new input fields are added. Whether an unknown PIN code is rejected or accepted with a warning = configurable, default **accept with warning**.)
- **Interim build:** `locations` as reference data; no `location_id` on roles, assignments, elections or reports.
- **Impacted phases:** 4, 5, 6, 13, 18, 24.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-03 Election type / levels truncated
- **SRS ref:** §8.1 "Election Type: National /", §8.2 "National Level • • •".
- **Problem:** Both lists are cut off after "National".
- **Proposed interpretation:** National is the only type and level. `election_levels` is kept as a configurable master seeded with one row: **National**. No other level is created.
- **Interim build:** Election type/level select shows only active `election_levels` rows; seeded "National" only.
- **Impacted phases:** 2, 13.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-04 Notification channel duplicates
- **SRS ref:** §2.1 "WhatsApp / Email / WhatsApp Notifications"; §13 rows "Election Announcement — WhatsApp / WhatsApp", "Voting Started — WhatsApp / WhatsApp / Website", "Result Published — WhatsApp / WhatsApp / Website".
- **Problem:** "WhatsApp" appears twice; the second entry was probably meant to be another channel (most likely Email).
- **Proposed channels:** WhatsApp, Email, Website (in-app). No SMS.
- **Proposed per-event matrix (to confirm):**

  | Event | Proposed channels | Literal SRS text |
  |---|---|---|
  | Registration / Membership Decision | WhatsApp, Email | WhatsApp / Email |
  | Payment Success / Failure | WhatsApp, Email | WhatsApp / Email |
  | Election Announcement | WhatsApp, **Email?** | WhatsApp / WhatsApp |
  | Nomination Submitted / Decision | WhatsApp, Email | WhatsApp / Email |
  | Voting Started | WhatsApp, **Email?**, Website | WhatsApp / WhatsApp / Website |
  | Voting Confirmation | Website, Email (where appropriate) | Website / Email where appropriate |
  | Result Published | WhatsApp, **Email?**, Website | WhatsApp / WhatsApp / Website |
  | OTP | WhatsApp, Email fallback (C-01) | (not in §13) |

- **Interim build:** Event × channel matrix stored in configuration/`notification_templates`; admin can enable/disable channels per event (§13). The "Email?" cells ship **disabled** until confirmed.
- **Impacted phases:** 20.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-05 Member search vs filtering
- **SRS ref:** §5 "सदस्यों की सामान्य Search सुविधा उपलब्ध होगी; इन विवरणों के आधार पर Filtering उपलब्ध नहीं होगी।" (general search is available; filtering on "these details" will not be available).
- **Problem:** "These details" is not defined.
- **Proposed interpretation:** One general search box matching name, Membership ID, Registration Reference, mobile and email. No advanced filters on profile details (gender, education, profession, designation, institution, experience, address, PIN).
- **Open sub-question:** Is a **status** filter allowed in the verification queue and member list (e.g. "Pending Verification", "Suspended")? Without it the verification queue cannot be a queue. (Proposed: **yes**, status-only filter; no profile-detail filters.)
- **Interim build:** search box + membership status filter only.
- **Impacted phases:** 8, 10, 24.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-06 Who verifies nominations
- **SRS ref:** §3 (Verification Officer verifies member **and nomination** documents), §9.2 step 6 ("Election Admin" verifies nominations).
- **Problem:** Two different actors are named.
- **Proposed interpretation:** Permission-based. `nominations.review` can be granted to a Verification Officer (assigned task) and/or an Election Officer (assigned election). `nominations.approve` / `nominations.reject` default to the **Election Officer of that election** and Super Admin.
- **Open sub-question:** Is approval a single step, or does the Verification Officer verify documents and the Election Officer then approve?
- **Interim build:** separate `review` and `approve/reject` permissions, both assignment-scoped; role defaults editable by Super Admin.
- **Impacted phases:** 4, 15.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-07 Candidate role
- **SRS ref:** §3 (Candidate listed as a role).
- **Problem:** Candidates are members who have filed a nomination; a separate account would duplicate identity.
- **Proposed interpretation:** "Candidate" is a **capability derived from a Member having a nomination/candidacy**, not a separate account or login. It is shown as a role in the RBAC matrix for documentation.
- **Interim build:** no `candidate` login; candidate screens are member screens gated by "has nomination".
- **Impacted phases:** 4, 14, 15.
- **Status:** AWAITING CONFIRMATION — Owner: Owner.

### C-08 Hindi PDF rendering
- **SRS ref:** §21 (DomPDF / Laravel Excel), §19 (Hindi & English).
- **Problem:** DomPDF does not do complex-script shaping. Devanagari conjuncts and vowel signs (matras) can render in the wrong order or as broken glyphs in ID cards, receipts and result PDFs.
- **Proposed interpretation:** Run a spike in Phase 1 rendering a fixed Hindi sample with DomPDF and a Devanagari font. If it fails, request approval to use **mPDF** (supports Indic shaping) or a headless Chromium renderer **only for PDFs that contain Hindi**, keeping DomPDF elsewhere.
- **Interim build:** a `PdfRenderer` interface so the engine can be swapped without touching callers.
- **Spike result (Phase 1, 2026-11-29): DomPDF FAILS.** DomPDF 3.1.6 writes Devanagari in logical code-point order with nominal glyphs (`क्षेत्र` → 7 glyphs with visible halants; `ि` not moved before its consonant; no reph). It also cannot load WOFF fonts. mPDF 8.3.1, tested in a scratch folder only, shapes correctly (`क्षेत्र` → 3 glyphs, `कार्य` → reph applied). Full evidence: [LOCALIZATION.md §5](LOCALIZATION.md#5-pdf--hindi-rendering-spike-c-08).
- **Decision needed:** (1) mPDF for PDFs containing Hindi, DomPDF for English-only *(recommended)*; (2) mPDF for all PDFs; (3) headless Chromium; (4) DomPDF only → English-only PDFs. Until decided, **no Hindi text is placed in PDFs**.
- **Licence (found 2026-11-30, missing from the original recommendation):** mPDF is **GPL-2.0-only** (DomPDF is LGPL-2.1). Whether that fits depends on how this software is delivered; not legal advice.
- **Asked 2026-11-30 (Phase 9):** owner answered "no preference" — **not** an approval of any engine. Interim: web card prints Hindi through the browser; server PDF only when the card text is English.
- **Impacted phases:** 1, 7, 9, 19, 24.
- **Status:** BLOCKED (Hindi PDFs) — AWAITING DECISION — Owner: Owner (stack change approval), Dev Lead (implementation).

### C-09 Timeline gaps
- **SRS ref:** §22.
- **Problem:** The 48-day estimate has no separate line for Public Website, Helpdesk, API consolidation, tamper-evident audit, security hardening, queue/scheduler, frontend completion, mock election/UAT or independent audit readiness (roadmap phases 21, 22, 25–29, 34, 36). §22 itself says the estimate may change.
- **Proposed interpretation:** Record for planning; re-estimate after Section A sign-off.
- **Status:** AWAITING CONFIRMATION — Owner: Owner.

### C-10 Seats / selections / NOTA / abstain
- **SRS ref:** §8.3 (Seats per position), §11.1, §11.2.
- **Problem:** Not defined: how many selections a voter makes in a multi-seat contest; whether a voter may skip a contest; NOTA.
- **Proposed interpretation:** Selections per contest = configurable `max_selections` (default **1**, and ≤ seats). Abstain = configurable per election, default **not allowed** (a voter who does not vote in a contest simply has no participation in it). **NOTA is not in the SRS and will not be built.**
- **Interim build:** single-seat, single-selection contests fully supported; multi-seat path built behind configuration and tested only after confirmation.
- **Impacted phases:** 13, 17, 18, 19.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-11 Ballot submission unit
- **SRS ref:** §11.1.
- **Problem:** Not stated whether all posts are voted in one submission or each post separately.
- **Proposed interpretation:** One vote record **per contest (position)**. The UI may present all contests of an election on one ballot page with one confirmation screen; the server stores one participation row + one anonymous ballot row per contest, all in one transaction.
- **Open sub-question:** May a voter vote for President now and Vice President later? (Proposed: **yes** — each contest is independent, since "no re-voting in the same contest" is per contest.)
- **Impacted phases:** 17, 18.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-12 Membership validity / renewal / expiry
- **SRS ref:** §4.3 (Expired status), §5 (Renewal), §7 (Annual / Renewal Fee).
- **Problem:** Validity period, renewal window, grace period and the effect of expiry are not defined. Lifetime memberships (no expiry) are also not addressed.
- **Proposed interpretation:** Validity is a property of the plan (`validity_months`, nullable = no expiry). Renewal window and grace period are settings. **The automatic expiry job stays disabled until these rules are confirmed.**
- **Impacted phases:** 5, 8, 9, 10, 16, 28.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-13 Draft status implies an account
- **SRS ref:** §4.3 (Draft), §4.2.
- **Problem:** A Draft that can be resumed requires the applicant to be identifiable before submission.
- **Proposed interpretation:** Account creation first (name, mobile, email, password + mobile OTP), then the registration application as **Draft**, saved and resumable.
- **Impacted phases:** 3, 6.
- **Status:** AWAITING CONFIRMATION — Owner: Owner.

### C-14 Vote confirmation reference
- **SRS ref:** §11.1 step 5.
- **Problem:** The behaviour of the reference is not defined.
- **Proposed interpretation:** The reference proves **that** the member voted in a contest, never **what** they chose. It is a random value shown once, stored only as a hash on the voter side (`voter_participations`), and never written to the ballot store, logs or notifications with any choice.
- **Impacted phases:** 17, 18, 20.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep + Owner.

### C-15 Consent not in the registration form
- **SRS ref:** §13 (WhatsApp requires user consent), §15 (Privacy Policy, Terms & Conditions pages), §4.1 (15 fields, no consent field).
- **Proposed interpretation:** Add consent **checkboxes** (not profile fields): (1) accept Terms & Conditions and Privacy Policy — required; (2) WhatsApp communication opt-in — optional, recorded with timestamp and source in `communication_consents`.
- **Open sub-question:** If a member does not opt in to WhatsApp, OTP must fall back to Email (C-01). Confirm that this is acceptable.
- **Impacted phases:** 3, 6, 20.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-16 Membership rejection reason
- **SRS ref:** §9.3 (mandatory reason for nomination rejection only).
- **Proposed interpretation:** Require a reason for membership rejection too (setting `membership.rejection_reason_required`, default **true**). Also require a reason for suspension.
- **Impacted phases:** 8, 10.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-17 Mandatory fields of the registration form (found in Phase 0)
- **SRS ref:** §4.1.
- **Problem:** The SRS lists the 15 fields but does not say which are mandatory.
- **Proposed interpretation:** All 15 fields mandatory; Experience accepts 0. A per-field "required" flag in settings allows the organization to relax individual fields without code changes.
- **Impacted phases:** 6.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-18 Email verification (found in Phase 0)
- **SRS ref:** §4.1 (Email: input type Email only; only the mobile number has OTP verification).
- **Problem:** Email OTP fallback (C-01), receipts and notifications all go to the email address, but the SRS does not require verifying it.
- **Proposed interpretation:** Verify email ownership with a one-time code **only if** Email is approved as an OTP fallback channel; otherwise store it unverified and mark it as such.
- **Impacted phases:** 3, 6.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-19 "Membership Fee Status" for voter eligibility (found in Phase 0)
- **SRS ref:** §10 "Active Membership और Membership Fee Status Verification".
- **Problem:** "Fee status" is not defined. Is it the registration fee, the current renewal fee, or any outstanding dues?
- **Proposed interpretation:** Per-election rule in `election_rules`: membership Approved and not Expired/Suspended on the cut-off date, **and** the fee for the current validity period captured (or the plan is zero-fee). The exact rule is chosen per election; no default is assumed.
- **Impacted phases:** 16.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-20 Login identifier and OTP login (found in Phase 0)
- **SRS ref:** §15 (Member Login), §20 (Secure Login, OTP Verification), §21 (Sanctum / Secure OTP Flow).
- **Problem:** Not stated whether members log in with mobile or email, with a password or with OTP only.
- **Proposed interpretation:** Login with **mobile number or email + password**. OTP is used at account creation, password reset, voting step-up and admin MFA. No OTP-only login unless confirmed.
- **Impacted phases:** 3, 25.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-21 Membership approval authority (found in Phase 0)
- **SRS ref:** §3 (Verification Officer: document verification), §4.2 step 5 ("Authorized Admin" verifies), §5 (Approve / Reject).
- **Problem:** Not clear whether the Verification Officer approves membership directly, or verifies documents and a Super Admin approves.
- **Proposed interpretation:** Permission-based. Default: the assigned Verification Officer may approve/reject (`members.approve`, `members.reject`); Super Admin can remove that permission and require a second approval through maker-checker (Phase 12).
- **Impacted phases:** 4, 8.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-22 Officer and member on one account (found in Phase 0)
- **SRS ref:** §3.
- **Problem:** An Election Officer or Verification Officer may also be a teacher-member. Not stated whether one login may hold both an admin role and a member profile, and whether officials may vote or contest (see BD-20).
- **Proposed interpretation:** **Separate accounts** by default — an admin account has no member profile; the same person uses a separate member account. A configurable conflict-of-interest rule (e.g. an Election Officer may not be a candidate in the election they administer) is enforced once BD-20 is confirmed.
- **Impacted phases:** 3, 4, 14, 16.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-23 Identity proof types and Aadhaar handling (found in Phase 0)
- **SRS ref:** §4.1 (Identity Proof — Document Upload), §2.2 (Aadhaar Authentication API excluded).
- **Problem:** Accepted document types are not listed. If members upload Aadhaar cards, the organization holds Aadhaar images and must decide on masking and retention.
- **Proposed interpretation:** Accept an identity document **upload only** (no document-number field — none exists in the 15 fields). Accepted document types = configurable list. Advise members to upload a **masked** Aadhaar. Files are stored on the private disk, streamed only to the owner and authorized verifiers, and never shown on public pages.
- **Impacted phases:** 6, 8, 35.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-24 Experience unit and Designation input (found in Phase 0)
- **SRS ref:** §4.1 (Experience — Number; Designation — Dropdown / Text).
- **Proposed interpretation:** Experience = whole **years** (0–60). Designation = dropdown from the master with an "Other" option that reveals a free-text input.
- **Impacted phases:** 5, 6.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-25 Position list fixed or extensible (found in Phase 0)
- **SRS ref:** §8.3 (National President / Vice President / General Secretary; "Admin … Positions … Configure कर सकेगा").
- **Problem:** Not clear whether these three are the complete list or a starting set.
- **Proposed interpretation:** A position master seeded with the three SRS positions. Each election selects positions from the master and sets seats. Adding new position types is permission-gated (`positions.manage`) and audited; confirm whether it is allowed at all.
- **Impacted phases:** 13.
- **Status:** AWAITING CONFIRMATION — Owner: Org Rep.

### C-26 Organization timezone (found in Phase 0)
- **SRS ref:** §8.1 (all schedule dates), §19.
- **Proposed interpretation:** Store all timestamps in UTC; display and interpret election schedule inputs in **Asia/Kolkata (IST)**. Server clocks synced with NTP.
- **Impacted phases:** 1, 13, 18.
- **Status:** AWAITING CONFIRMATION — Owner: Owner.

### C-27 Laravel 12 support window (found in Phase 0)
- **SRS ref:** §21 (Backend: Laravel 12).
- **Problem:** Per the Laravel support policy, Laravel 12 bug fixes ended on **13 Aug 2026** and security fixes end on **24 Feb 2027** — about three months from today (2026-11-29). An election-grade system going live after that date would run on an unsupported framework.
- **Proposed interpretation:** Build on **Laravel 12 as the SRS specifies** (no substitution without approval). Request approval to upgrade to the current Laravel major before go-live (Phase 37), and keep code free of deprecated APIs so the upgrade is small.
- **Impacted phases:** 1, 37.
- **Status:** AWAITING CONFIRMATION — Owner: Owner.

---

## Section C — Business rules referenced but not defined (do not invent)

Each rule below is built **configurable** or left **BLOCKED** until confirmed. "Interim" says what the code does meanwhile.

| ID | Undefined rule | SRS ref | Phase | Interim | Owner | Status |
|---|---|---|---|---|---|---|
| BD-01 | Organization's real name, logo, branding | §27 | 9, 21 | `website_settings` placeholders | Org Rep | AWAITING |
| BD-02 | Who is eligible to become a member (minimum age, profession, etc.) | §4 | 6 | No eligibility rule enforced beyond field validation | Org Rep | AWAITING |
| BD-03 | Membership plans, fee amounts, validity period | §7 | 5 | Admin-configured; no seeded amounts | Org Rep | AWAITING |
| BD-04 | Membership ID / Registration Reference / Nomination ID / Receipt number formats | §4.2, §9.2, §7 | 6, 7, 8, 14 | Configurable pattern via `id_sequences`; placeholder prefix | Org Rep | AWAITING |
| BD-05 | Renewal window, grace period, effect of expiry | §4.3, §7 | 10 | Expiry job disabled (C-12) | Org Rep | AWAITING |
| BD-06 | Re-application after rejection | §4.3 | 6, 8 | Re-application blocked; admin can reopen | Org Rep | AWAITING |
| BD-07 | Which profile corrections require re-verification | §5 | 10 | All identity fields admin-only; audited | Org Rep | AWAITING |
| BD-08 | Status of bulk-imported members | §5 | 10 | Import creates Pending Verification; no notifications | Org Rep | AWAITING |
| BD-09 | Fields shown on QR verification page and public candidate list | §5.1, §9.3 | 9, 15 | Allow-list setting; default name + membership no. + status + validity | Org Rep | AWAITING |
| BD-10 | GST / tax on fees; receipt vs tax invoice | §7 | 7 | Receipt only; no tax lines | Org Rep | AWAITING |
| BD-11 | Refund policy (registration, renewal, nomination fees) | §7 | 7, 14 | Refund **records** only; no automatic refunds | Org Rep | AWAITING |
| BD-12 | Payment settlement and accounting treatment | §7 | 7 | Not modelled beyond reconciliation | Org Rep | AWAITING |
| BD-13 | Candidate eligibility criteria per post | §8.3 | 14 | Per-election rules in `election_rules`; default = Approved member only | Org Rep | AWAITING |
| BD-14 | Contesting multiple posts in one election | §9.3 | 14 | Setting `allow_multiple_posts`, default **false** | Org Rep | AWAITING |
| BD-15 | Nomination edit after submission | §9.3 | 14 | Not allowed after submit | Org Rep | AWAITING |
| BD-16 | Candidate withdrawal procedure (who initiates, approval) | §8.1 | 15 | Candidate-initiated until Withdrawal Date; no approval step | Org Rep | AWAITING |
| BD-17 | Uncontested posts / posts with no candidates | §8.3 | 15, 19 | Flag for authorized decision; no auto-declaration | Org Rep | AWAITING |
| BD-18 | Ballot order of candidates | §11.1 | 15 | Setting: alphabetical (default) / random / manual | Org Rep | AWAITING |
| BD-19 | Voter eligibility rules, minimum membership duration value, cut-off date | §10 | 16 | Per-election rule values required before voter list generation | Org Rep | AWAITING (values per election) |
| BD-20 | Whether officials / candidates may vote | §10 | 16 | Setting per election; default **allowed** for candidates, officials use separate accounts (C-22) | Org Rep | AWAITING |
| BD-21 | Voter list publication location and visible fields | §10 | 16 | Members see own eligibility only; no public list | Org Rep | AWAITING |
| BD-22 | Seats, selections per contest, abstain, NOTA | §8.3 | 13, 18 | See C-10 | Org Rep | AWAITING |
| BD-23 | Vote confirmation reference behaviour | §11.1 | 17 | See C-14 | Org Rep + Owner | AWAITING |
| BD-24 | Visibility of live tallies / turnout during voting | §14 | 17, 23 | Per-candidate tallies hidden until close; turnout counts visible to admins | Org Rep + Owner | AWAITING |
| BD-25 | "Who voted" participation reports | §16 | 24 | **Not available** | Org Rep + Owner | AWAITING |
| BD-26 | Tie-breaking rules | §12 | 19 | Must be configured before voting; else "Tie — Pending Authorized Decision" | Org Rep | AWAITING |
| BD-27 | Which actions require maker-checker | §14 | 12 | Per-action toggle; default **on** for all candidate actions in roadmap Phase 12 | Org Rep | AWAITING |
| BD-28 | Election cancellation, postponement, schedule change after publication | §8 | 13 | Not available; schedule locked progressively | Org Rep | AWAITING |
| BD-29 | Voting window extension after an outage | §11.2 | 18 | Not available | Org Rep | AWAITING |
| BD-30 | Result dispute, recount and challenge process | §12, §27 | 19 | Recount = reproducible re-run only; no result change path | Org Rep | AWAITING |
| BD-31 | Ballot and personal data retention periods | §19 | 35 | Retain indefinitely; no purge job | Org Rep | AWAITING |
| BD-32 | OTP delivery channel | §4.1, closing note | 3 | See C-01 | Org Rep | AWAITING |
| BD-33 | Admin MFA method | §20 | 3 | Proposed: TOTP authenticator app, Email OTP fallback; SMS excluded | Owner | AWAITING |
| BD-34 | WhatsApp BSP and email provider | §13, §21 | 20 | Provider-agnostic drivers; `log` driver locally | Owner | AWAITING |
| BD-35 | Support ticket statuses and handling role | §17 | 22 | Open / In Progress / Resolved / Closed; `support.*` permissions | Org Rep | AWAITING |
| BD-36 | Contact form vs contact information only | §15 | 21 | Information only | Org Rep | AWAITING |
| BD-37 | RPO / RTO values | §19 | 35 | Not set | Owner | AWAITING |
| BD-38 | Expected member count and concurrent voters (server capacity) | §19 | 33, 37 | Not set | Owner | AWAITING |
| BD-39 | Election levels other than National | §8.2 | 13 | None (C-03) | Org Rep | AWAITING |
| BD-40 | Any new election, membership or financial rule | all | all | Never added without written approval | Org Rep | STANDING RULE |
| BD-41 | Dropdown values for Gender, Education Qualification, Profession, Designation (found in Phase 2) | §4.1 | 5, 6 | Placeholder values seeded with `is_placeholder = true` (`MasterOptionPlaceholderSeeder`); administrators replace them | Org Rep | AWAITING |
| BD-42 | Default permissions of the Election Officer and Verification Officer roles (found in Phase 4) | §3 | 4 | Proposed defaults in `config/rbac.php` (`docs/RBAC.md` §3), applied once; Super Admin edits them on *Roles & permissions* | Org Rep | AWAITING |
| BD-43 | How verification tasks are given to Verification Officers — manual or automatic distribution (found in Phase 4) | §3 | 4, 8, 15 | Manual assignment only (`AssignmentService`); no automatic distribution | Org Rep | AWAITING |
| BD-45 | Membership start and expiry date rule (found in Phase 8) | §4.3, §5.1 | 8, 9, 10 | Starts on the approval date (India); last valid day = start + plan months − 1 day; no validity on the plan = no expiry date | Org Rep | AWAITING |
| BD-46 | May the public look up a member by membership number (SRS §15 "Membership Verification")? (found in Phase 9) | §15 | 9, 21 | Not offered: verification only by the QR token | Org Rep | AWAITING |
| BD-47 | Start date of a renewed period (found in Phase 10) | §5, §7 | 10 | Renewed in time: the day after the old last day; renewed later: the day of renewal | Org Rep | AWAITING |
| BD-50 | Who receives the election announcement (found in Phase 13) | §13 | 13, 20 | Approved members with active accounts | Org Rep | AWAITING |
| BD-51 | What may still change after publication, and how (found in Phase 13; see BD-28) | §8 | 13 | Nothing that the second person approved (texts, schedule, posts, seats); rules until their own lock point | Org Rep | AWAITING |
| BD-52 | Which nomination fields must be filled, and text limits (found in Phase 14) | §9 | 14 | All of manifesto, introduction and at least one document are required; manifesto up to 10,000 and introduction up to 2,000 characters; up to 5 documents of 5 MB (PDF, JPEG, PNG) | Org Rep | AWAITING |
| BD-54 | May the final candidate list be published after the voting start? (found in Phase 15; see BD-28, BD-29) | §8.1 | 15 | No: it would shorten the voting period | Org Rep | AWAITING |
| BD-55 | Can a decision on a nomination be changed or appealed? (found in Phase 15) | §9.3 | 15 | No: decisions are final | Org Rep | AWAITING |
| BD-56 | What happens if a candidate stops being an approved member after the approval? (found in Phase 15) | §9.3 | 15, 19 | Shown to both people who publish the list; not removed automatically | Org Rep | AWAITING |
| BD-58 | Must a membership be valid on the cut-off date although its status is still Approved? (found in Phase 16; see BD-05, C-12) | §10 | 16 | Decided per election; without a decision there is no list | Org Rep | AWAITING |
| BD-59 | Membership status that counts for voters (found in Phase 16) | §10 | 16 | Approved on the cut-off date and also when the list is generated | Org Rep | AWAITING |
| BD-60 | How the minimum membership duration is counted (found in Phase 16) | §10 | 16 | From the first day of the first membership period to the cut-off day; interruptions do not matter | Org Rep | AWAITING |
| BD-61 | What an authorized amendment of the frozen list may do (found in Phase 16) | §10 | 16 | Add Approved members (also against the rules, with reason and second person) and remove listed ones; not once voting has begun | Org Rep | AWAITING |
| BD-62 | May a voter list be frozen or amended after the voting start? (found in Phase 16; see BD-29) | §10 | 16 | No | Org Rep | AWAITING |
| BD-63 | What happens if a listed voter loses the membership after the list was made? (found in Phase 16) | §10 | 16, 18 | Shown to the people who approve; not removed automatically | Org Rep | AWAITING |
| BD-64 | May a member have more than one voting session at the same time? (found in Phase 17) | §11.1, §11.2 | 17, 18 | No: a new step-up code ends the earlier session | Org Rep | AWAITING |
| BD-65 | What happens if a ballot box does not pass its integrity check? (found in Phase 17; see BD-29) | §11.2 | 17, 19, 39 | Voting stays closed, critical log entry; nothing is changed or decided automatically | Org Rep + Owner | AWAITING |
| BD-66 | Who receives "Voting Started"? (found in Phase 18; see BD-50) | §13 | 18, 20 | Everybody on the frozen voter list with an active account | Org Rep | AWAITING |
| BD-67 | When is an email for "Voting Confirmation" appropriate (SRS: "Website / Email where appropriate")? (found in Phase 18) | §13 | 18, 20 | Always; it names the election only and can be switched off | Org Rep | AWAITING |
| BD-68 | Who receives "Result Published"? (found in Phase 19; see BD-50, BD-66) | §13 | 19, 20 | Every Approved member with an active account | Org Rep | AWAITING |
| BD-69 | What happens to a post for which nobody voted, also if it has only one candidate? (found in Phase 19; see BD-17) | §12 | 19 | Nobody is declared elected; authorized decision like a tie | Org Rep | AWAITING |
| BD-70 | Who decides a tie, and when? (found in Phase 19; see BD-26) | §12 | 19 | A Super Admin proposes, a second one approves, after the count and before verification is completed; the adopted rule is shown to both | Org Rep | AWAITING |
| BD-71 | What does the public result show? (found in Phase 19) | §12, §15 | 19, 21 | Every candidate with name, votes and rank, the elected ones marked, votes cast and turnout per post | Org Rep | AWAITING |
| BD-72 | When is an election archived, and by whom? (found in Phase 19) | §8.1 | 19, 35 | Never automatically; no function | Org Rep | AWAITING |
| BD-57 | What exactly the Scrutiny Date allows, and who ends scrutiny (found in Phase 15) | §8.1 | 15 | Review and decisions from that moment on, until an officer completes scrutiny | Org Rep | AWAITING |
| BD-53 | When a nomination fee counts as paid in time (found in Phase 14) | §9.2 | 14 | Payment can be started only inside the nomination window; it counts if it is confirmed while its order is valid, or later while the window is still open; otherwise it is recorded and flagged for review | Org Rep | AWAITING |
| BD-49 | Who may check a request, and how long a request stays open (found in Phase 12) | §14 | 12 | Checker: `approvals.check` plus the action's own permission and scope; no time limit | Org Rep | AWAITING |
| BD-48 | Which elections count as "Available Elections" for a member (found in Phase 11) | §6 | 11, 13, 16 | Every announced election that is not over, shown to every signed-in member; eligibility is shown from Phase 16 | Org Rep | AWAITING |
| BD-44 | Source of Location Master data (states, districts, PIN codes) and who maintains it (found in Phase 5) | §2.1, §22 | 5, 6 | Nothing seeded; administrators add entries or import a CSV (`eams:import-locations`) | Org Rep | AWAITING |

---

## Section D — Technical decisions needing approval

These are not SRS business rules, but they change the stack or the security posture, so they are recorded here for the Project Owner. Recommendations and reasons are in [PROJECT_AUDIT.md §9](PROJECT_AUDIT.md#9-key-technical-decisions).

Approved for development by the Project Owner in chat on 2026-11-29 ("Approve and continue"), except where noted.

| ID | Decision | Recommendation | Status |
|---|---|---|---|
| T-01 | RBAC implementation | Custom, using the SRS table names `roles`, `permissions`, `role_permissions` + `users.role_id` | APPROVED 2026-11-29 |
| T-02 | Bilingual column convention | `*_en` / `*_hi` columns (not JSON) | APPROVED 2026-11-29 |
| T-03 | Queue / cache / session drivers | `database` for all three; Redis only if approved | APPROVED 2026-11-29 |
| T-04 | Razorpay integration | Laravel HTTP client + own HMAC-SHA256 verification behind `PaymentGatewayInterface` (no SDK) | APPROVED 2026-11-29 |
| T-05 | QR library | `endroid/qr-code` (SVG output, no GD requirement for SVG) | APPROVED 2026-11-29 |
| T-06 | Manifesto HTML sanitizer | `symfony/html-sanitizer` with a strict allow-list | APPROVED 2026-11-29 |
| T-07 | PDF engine | DomPDF per SRS; mPDF fallback only if C-08 spike fails | APPROVED 2026-11-29 for DomPDF; **spike failed → engine change awaits decision (C-08)** |
| T-08 | Test database | MySQL 8 test schema (concurrency and locking tests need real InnoDB) | APPROVED 2026-11-29 |
| T-09 | Fonts | Self-hosted Noto Sans + Noto Sans Devanagari (no third-party font CDN) | APPROVED 2026-11-29 |
| T-10 | Project location | Move the working copy out of OneDrive (sync of `vendor/`, `node_modules/`, private uploads) | DECIDED 2026-11-29: **keep in OneDrive for now**; revisit before real documents are uploaded |
| T-11 | Laravel version at go-live | See C-27 | AWAITING (C-27) |

---

## Section E — Interim implementations now in code

Open items above that code already depends on, and exactly what that code does until the owner decides. Changing a decision means changing only the listed place.

| Item | Phase | Interim behaviour in code | Where to change |
|---|---|---|---|
| C-01 OTP channel | 3 | Channels in order `whatsapp,email`; WhatsApp only with consent and a real Business API driver; otherwise Email. `mobile_verified_at` set only when the OTP reached the mobile; Email OTP marks the email verified | `OTP_CHANNELS`, `config/otp.php`, `AccountRegistrationService` |
| C-13 Account before Draft | 3 | Account (name, mobile, email, password) created after OTP; membership Draft in Phase 6 | `AccountRegistrationService` |
| C-15 Consent | 3 | Registration checkboxes: Terms & Privacy (required, `users.terms_accepted_at`), WhatsApp (optional, `communication_consents`) | `RegisterRequest`, `register.blade.php` |
| C-18 Email verification | 3 | Email marked verified only when an OTP was delivered by Email | `AccountRegistrationService` |
| C-20 Login identifier | 3 | Mobile or email + password; no OTP-only login | `PasswordAuthenticator`, `LoginIdentifier` |
| C-22 Separate accounts | 3 | Admin accounts only at `/admin/login`, member accounts only at `/login`; re-checked per request | `PasswordAuthenticator`, `EnsureAccountAudience` |
| BD-33 Admin MFA method | 3 | OTP (WhatsApp with consent / Email) on every admin login; no TOTP yet | `AdminMfaService` |
| BD-34 WhatsApp provider | 1, 3 | No real driver yet → WhatsApp OTP unavailable → Email fallback | `config/whatsapp.php`, new driver in Phase 20 |
| BD-41 Master values | 2 | Placeholder values flagged `is_placeholder` | Masters screen (Phase 5) |
| C-06 Nomination verification | 4 | `nominations.review` for both officer roles (assignment-scoped); `nominations.approve` / `reject` for the Election Officer of that election and Super Admin | `config/rbac.php` `default_grants`, Roles & permissions screen |
| C-07 Candidate role | 4 | Role row exists for the matrix; holds no permissions; candidate access is member ownership | `config/rbac.php`, `NominationPolicy` |
| C-21 Membership approval | 4 | Assigned Verification Officer may verify / approve / reject; Super Admin can remove the grant | `config/rbac.php` `default_grants`, Roles & permissions screen |
| BD-42 Officer default grants | 4 | Proposed defaults applied once (seeder on role creation; migration `2026_11_29_220100` for empty roles); never re-applied | `config/rbac.php`, Roles & permissions screen |
| BD-43 Task distribution | 4 | Manual assignment of each task by an administrator | `AssignmentService` |
| BD-33 Reset MFA | 4 | "Reset sign-in verification" cancels open MFA codes and clears login lockouts (no TOTP to remove yet) | `AdminUserService::resetMfa` |
| Settings module | 4 | Read-only skeleton showing technical values; editable settings arrive with the modules that own them | `SettingsController` |
| BD-03 Plans and fees | 5 | No plan, fee or validity seeded; administrators create plans; 0.00 = no payment due; plan code and currency fixed after creation | Membership plans screen |
| C-12 Validity | 5 | `validity_months` optional (blank = not defined); no expiry is applied (job disabled until BD-05) | Membership plans screen, Phase 10 |
| BD-10 Tax on fees | 5 | No tax added or shown | `MembershipPlanService` |
| BD-41 Placeholder masters | 5 | Saving a value on the Masters screen confirms it (clears the placeholder flag); values in use can only be deactivated | `MasterOptionService` |
| C-24 Designation "Other" | 5 | The registration form (Phase 6) shows a free-text box for the Designation value with code `other` | Masters screen, Phase 6 form |
| C-02 Location Master | 5 | Address reference only; PIN lookup `Location::lookupPin()` returns active entries (a PIN may map to several districts); unknown-PIN handling decided in Phase 6 (proposed: accept with warning) | `Location`, Phase 6 |
| BD-44 Location data / import format | 5 | CSV (UTF-8) import, all-or-nothing; `.xlsx` once Laravel Excel is added (member import, Phase 10) | `LocationImporter` |
| C-13 Account before Draft | 6 | One application (Draft) per member account, created from the member area after the Phase 3 account OTP; saved step by step and resumable | `MembershipApplicationService` |
| C-17 Mandatory fields | 6 | All fifteen fields required before submission (mobile / email are the account's); Draft may be incomplete | `eams.registration.required_fields` |
| C-01 / BD-34 Mobile verified | 6 | Submission does **not** require a WhatsApp-verified mobile while no WhatsApp provider exists (OTPs go by email); the status is shown to the applicant and recorded on submission | `EAMS_REQUIRE_VERIFIED_MOBILE` (default false) |
| BD-04 Registration Reference | 6 | `REG-` + 10 random Crockford base-32 characters (CSPRNG, unique index, retried on collision) | `EAMS_REGISTRATION_REFERENCE_PREFIX`, `RegistrationReference` |
| C-02 Unknown PIN | 6 | Accepted with a warning; linked to the Location Master only when the PIN maps to exactly one place | `EAMS_UNKNOWN_PIN` (`warn` / `reject`) |
| C-23 Identity proof | 6 | Upload only (no document number); PDF, JPEG or PNG up to 5 MB; applicants advised to mask Aadhaar; visible only to the applicant, Super Admin and the assigned Verification Officer | `eams.uploads.identity_proof`, `MemberPolicy::viewDocuments` |
| C-24 Experience / Designation | 6 | Experience whole years 0–60; Designation value with code `other` requires a free-text designation | `eams.registration.experience_max_years`, `ApplicationPersonalRequest` |
| SRS §4.3 transitions | 6 | Roadmap's proposed map in config; only Draft → Submitted is used so far; nothing leaves Rejected (BD-06) | `eams.membership.transitions`, `MembershipStatusMachine` |
| BD-02 Eligibility | 6 | No age, eligibility or experience rule; date of birth must be in the past (after 1900-01-01, technical) | `ApplicationPersonalRequest` |
| BD-06 Re-application | 6 | One application per account; a rejected application cannot be reopened or replaced | `MembershipApplicationService`, transitions |
| C-10 Selections | 17 | Exactly one selection per contest; a contest with more is refused until confirmed; no abstain vote, no NOTA | `BallotCastService`, `BallotPaper` |
| C-11 Submission | 17 | One or several contests per submission, together or not at all; the other contests can be voted on later | `BallotCastService` |
| C-14 / BD-23 Reference | 17 | `VOTE-` + 16 random Crockford characters per contest, returned once, stored as a keyed hash on the participation | `ConfirmationReference`, `voting.reference_length` |
| BD-24 Live tallies | 17 | Votes per candidate refused until the box is closed and sealed; turnout numbers available | `VOTING_LIVE_TALLIES`, `AnonymousBallotStore::tally` |
| BD-63 Membership lost, at voting | 17 | The frozen list decides; a membership lost afterwards does not stop the vote | `VoterEligibilityService` |
| BD-26 Tie-breaking | 19 | No rule is applied by the system. The rule adopted for the election (text) is shown; two authorized people decide who is elected among the candidates with equal votes | `ResultCalculator`, `ResolveTieAction` |
| BD-70 Deciding a tie | 19 | Permission `results.resolve_tie` (Super Admin by default) and a second person; only while the election is being counted; once | `ResolveTieAction` |
| BD-69 / BD-17 No votes | 19 | A candidate without a vote is never declared elected automatically, also if uncontested; decided like a tie | `ResultCalculator` |
| C-10 Several seats | 19 | The candidates with the most votes, as many as seats; equal votes at the last seat are a tie. Counted, but such elections cannot be published until confirmed | `ResultCalculator` |
| R-12 Count | 19 | Started by a person with `results.count` after voting has closed; once; needs intact, sealed boxes | `ResultService::count` |
| R-12 Verification | 19 | A second count from the ballots must give the same numbers and check value; it can be repeated | `ResultService::verify` |
| R-12 Approval and publication | 19 | Two separate two-person steps; publication on or after the Result Date | `ApproveResultAction`, `PublishResultAction` |
| BD-30 Corrections | 19 | None: a published result cannot be changed | `ElectionResult` |
| BD-71 Public result | 19 | Names, votes, ranks, elected, votes cast, turnout; PDF in English | `ElectionResults`, `public/results` |
| BD-68 Recipients of Result Published | 19 | Approved members with active accounts, once; website (WhatsApp, email: C-04) | `NotifyResultPublished`, `RESULTS_PUBLISHED_EMAIL` |
| BD-24 Numbers before the count | 19 | The results page shows turnout only until the votes are counted | `Admin\ResultController` |
| BD-72 Archiving | 19 | Not built | — |
| C-01 Step-up channel | 18 | The channels of the one-time codes (WhatsApp with consent and provider, otherwise email); limits per account, not per internet address | `VotingFlow::sendCode` |
| C-04 Voting Started | 18 | Website always; WhatsApp with template, consent and provider; email off until confirmed | `VotingStarted`, `VOTING_STARTED_EMAIL`, `WHATSAPP_VOTING_STARTED_TEMPLATE` |
| C-11 Ballot page | 18 | All open posts on one page; "not now" is preselected and means no participation; the rest can be voted on later | `member/voting/ballot` |
| C-14 Reference | 18 | Shown in the answer to the submission; the same submission sent again gets the same one; not in messages or on the dashboard | `VoteReceipt`, `ConfirmationReference::of` |
| BD-09 Candidates on the ballot | 18 | Number and name, and of the public list's fields membership number, photo, designation and institution | `VotingController::fields` |
| BD-29 Extension after an outage | 18 | Does not exist | — |
| BD-66 Recipients of Voting Started | 18 | Frozen list, active accounts, once per election | `NotifyVotingStarted` |
| BD-67 Email confirmation | 18 | On; names the election only | `VOTING_CONFIRMATION_EMAIL`, `VoteRecorded` |
| BD-64 Idle time | 18 | 5 minutes without use; the page keeps the session alive while it is used | `VOTING_IDLE_MINUTES` |
| BD-64 Voting sessions | 17 | One per member and election; 15 minutes; the step-up code must be at most 5 minutes old and opens one session | `config/voting.php`, `VotingSessionService` |
| BD-65 Failed check | 17 | Voting stays closed, critical log entry, `eams:voting:check-boxes` shows the numbers | `ElectionLifecycle`, `BallotBoxCheck` |
| BD-19 Voter rules | 16 | Cut-off, minimum months, validity and fee check must all be decided per election; the list is generated after the cut-off | `VoterRules::REQUIRED`, election rules screen |
| C-19 Fee status | 16 | Per election: the fee of the membership period on the cut-off date, or the registration fee; no fee due counts as paid, a (partly) refunded one does not | `VoterEligibilityCheck`, rule `voter_fee_check` |
| BD-58 Validity | 16 | Per election, rule `voter_validity_required`; the last valid day counts | `VoterEligibilityCheck` |
| BD-59 Status | 16 | Approved on the cut-off (status history, to the second) and at generation | `VoterListService::statusesOnCutoff` |
| BD-60 Duration | 16 | First day of the first period + months ≤ cut-off day (India) | `VoterEligibilityCheck` |
| BD-20 Candidates as voters | 16 | Allowed unless the election's rule says no; then the final candidate list must be published first | rule `candidates_may_vote` |
| BD-21 Publication | 16 | Members see their own entry and reason from publication on; no public list; exports hold number, name and result | `VoterLists::ownStatus`, `VoterListExport` |
| BD-61 Amendments | 16 | Super Admin by default; up to 200 members per request; new frozen version; the rules' result is shown, not enforced | `AmendVoterListAction` |
| BD-62 After the voting start | 16 | No freeze, no amendment | `elections.voter_list.allow_changes_after_voting_start` |
| BD-63 Membership lost | 16 | Shown, not removed | `VoterLists::noLongerApproved` |
| C-06 Review and decision | 15 | Document check and decision are separate steps with separate permissions; one person may hold both; approval needs a positive check | `NominationReviewService`, `elections.scrutiny.approval_requires_checked_documents` |
| BD-43 Review tasks | 15 | Only Super Admin hands nominations to Verification Officers; access ends with the decision or withdrawal | `NominationPolicy::assignReviewer` |
| BD-57 Scrutiny | 15 | From the Scrutiny Date (server time) until an officer completes it; needs every nomination decided and no running fee payment | `ElectionLifecycle::scrutinyOpen`, `completeScrutiny` |
| BD-55 Decisions | 15 | Final | `NominationStatusMachine` |
| BD-16 Withdrawal | 15 | By the candidate, no approval, reason optional, until the Withdrawal Date and before the final list; unpaid nominations too; no automatic refund | `NominationService::withdraw`, `ElectionLifecycle::withdrawalOpen` |
| BD-54 Final list | 15 | At / after the Final Candidate Date, before the voting start, by two people; cannot be changed afterwards | `PublishFinalCandidatesAction`, `elections.final_list` |
| BD-17 Posts without or with too few candidates | 15 | Shown, not decided: the list can be published; a post without candidates keeps voting closed; uncontested posts are voted on like others until decided | `CandidateList`, `ElectionLifecycle::votingBlockers` |
| BD-18 Ballot order | 15 | Alphabetical by the nomination's name; random drawn when published; manual entered by the maker and approved | `PublishFinalCandidatesAction` |
| BD-56 Membership lost | 15 | Shown, not removed | `CandidateList::isFlagged` |
| BD-09 Public candidate list | 15 | Name and membership number; other fields only from a fixed set | `EAMS_PUBLIC_CANDIDATE_FIELDS`, `CandidateList::FIELDS` |
| Nomination Decision message | 15 | Email with the reason; WhatsApp without it, only with consent, template and a real provider | `NominationDecision` |
| BD-52 Required fields | 14 | Manifesto, introduction and documents are required; limits in config | `config/elections.php` (`nomination.*`), `config/eams.php` (`uploads.nomination_document`) |
| BD-53 Fee paid in time | 14 | Orders only inside the window; confirmed within the order's validity counts even if the window closed a moment earlier; later only while the window is open; otherwise flagged `nomination_closed` | `NominationFeeHandler`, `NominationService::confirmPayment` |
| BD-13 Who may nominate | 14 | Members with status Approved; the criteria text is shown to applicants, reviewers decide. A passed validity date alone does not stop a nomination while the expiry job is off (BD-05, C-12) | `NominationService::isEligibleMember` |
| BD-14 Several posts | 14 | One post per election unless the election's rule allows more; rejected and withdrawn nominations do not count; the same post never twice | `NominationService::problem`, rule `allow_multiple_posts` |
| BD-15 Editing | 14 | Nothing can be edited after submission | no route |
| BD-04 Nomination ID | 14 | `NOM-` + 10 random Crockford base-32 characters; given when Submitted (after payment if there is a fee) | `EAMS_NOMINATION_ID_PREFIX`, `NominationNumber` |
| Nomination fee | 14 | Post's fee, else the election's; must be decided before publication (0 = none); fixed from publication; frozen on the nomination at submission | `NominationFee`, `config/elections.php` (`locks.fees`) |
| Unpaid nominations | 14 | Stay Payment Pending; the candidate can withdraw them (Phase 15) | `NominationStatusMachine` |
| Nomination Submitted message | 14 | Email; WhatsApp only with consent, template and a real provider | `NominationSubmitted` |
| Schedule | 13 | Eight dates with time of day in Indian time; order as in the roadmap; a window includes its start and excludes its end; nomination start must be in the future when published | `ElectionSchedule`, `ElectionService::publishBlockers` |
| BD-28 / BD-51 Locks | 13 | Texts, schedule and posts fixed from publication (stricter than the roadmap's latest points); candidate rules from nominations, ballot rules from final candidates, voter and tie rules from voting | `config/elections.php`, `ElectionLocks` |
| Publication | 13 | Needs texts in both languages, all dates, at least one active post, and a second person; published elections cannot be cancelled or postponed | `PublishElectionAction` |
| C-10 Seats | 13 | Any seats can be prepared; more than one seat / selection cannot be published until confirmed | `EAMS_ELECTION_MULTI_SEAT_CONFIRMED` |
| C-25 Positions | 13 | Only the three seeded posts; no screen to add others | `ElectionReferenceSeeder` |
| BD-13 / BD-26 | 13 | Candidate eligibility and tie-breaking are recorded as text; nothing is applied automatically | `ElectionRules` |
| Lifecycle | 13 | Time-driven: nominations open / close, scrutiny, voting open / close. Scrutiny → withdrawal → final candidates are decisions (Phase 15) | `ElectionLifecycle` |
| C-04 / BD-50 Announcement | 13 | Email off until confirmed; WhatsApp only with consent, template and a real provider; approved members; once | `config/elections.php`, `AnnounceElection` |
| BD-27 Two-person actions | 12 | All twelve candidate actions need a second person; switched off only by name in the server configuration | `config/approvals.php`, `EAMS_APPROVAL_SWITCHED_OFF` |
| BD-28 / BD-29 | 12 | Cancellation, schedule change after publication and voting-window change cannot be registered | `available => false` |
| BD-49 Checkers and expiry | 12 | Both permissions and scope; comment required to approve and to reject; no expiry until hours are set | `ApprovalService`, `EAMS_APPROVAL_EXPIRES_AFTER_HOURS` |
| Carrying out | 12 | Immediately with the approval, in the same transaction; a request whose maker may no longer act cannot be approved, only rejected | `ApprovalService::decide` |
| C-21 Second approval for memberships | 12 | Not switched on (not in the roadmap's action list) | — |
| BD-48 Available elections | 11 | Published until the result is published; Drafts and archived elections never | `MemberElections::available` |
| C-14 / BD-23 Reference on the dashboard | 11 | Not shown again: only a hash is stored (roadmap Phase 11 lists it, C-14 says shown once) | `member/voting` |
| My Voting | 11 | Only after voting has started; contests of the frozen list the member is eligible in, or voted in | `MemberElections::voting` |
| BD-07 Own editing | 11 | Closed; if fields are opened, Approved members only | `MemberManagementService::correctOwn` |
| Password change | 11 | Current password required; no notification (not in SRS §13) | `PasswordChangeService` |
| BD-05 Renewal window | 10 | Renewal closed until both limits (days before / after the last valid day) are set; a payment started inside the window is honoured when it is confirmed later | `EAMS_RENEWAL_*`, `RenewalService` |
| BD-05 / C-12 Expiry | 10 | Job does nothing without the switch and grace days; Approved members only, suspended members keep their status | `EAMS_MEMBERSHIP_EXPIRY_*`, `MembershipExpiryService` |
| BD-47 Renewal dates | 10 | In time: the day after the old last day; late: the day of renewal; a period that has not started cannot be renewed again; an Expired member becomes Approved; new card | `RenewalService::renew` |
| Renewal plan and fee | 10 | Same plan (must be active); the plan's renewal fee when the order is created; no plan change on renewal | `PaymentService::startRenewalPayment` |
| Renewal money that cannot be applied | 10 | Recorded and flagged for review (BD-11); the member cannot pay again until a full refund is recorded | `RenewalFeeHandler` |
| BD-07 Corrections | 10 | Only administrators with `members.edit`; reason required; audited; no re-verification and no status change; mobile, email, photo and identity proof are not corrected here; members edit nothing themselves | `MemberManagementService`, `eams.membership.self_editable_fields` |
| Suspend / reactivate | 10 | Reason required to suspend; no notification (not in SRS §13); reactivating restores Approved | `MemberManagementService` |
| BD-08 Import | 10 | Pending Verification, no notification or consent, sign-in by password reset; no documents or fees, so not approvable yet | `MemberImporter` |
| C-05 Member list | 10 | General search plus status filter | `MemberDirectory` |
| C-08 Member PDF | 10 | English only; refused when a row has Hindi text | `MemberExportService` |
| BD-09 Public fields | 9 | Name, membership number, status, validity; only from a fixed set (never contact or identity data) | `eams.card.verification_fields`, `CardService::PUBLIC_FIELDS` |
| BD-46 Lookup by number | 9 | Not built | — |
| Card validity | 9 | Valid through the last valid day (India time); after it the card reads "validity ended" although the membership status is not changed automatically (C-12, BD-05) | `CardService` |
| Replaced / revoked card | 9 | Verifies as "no longer valid" and shows nothing about the member | `CardService::verify` |
| C-08 Card PDF | 9 | English-only PDF; with any Hindi text no PDF is produced (never a card with parts missing) — use the browser's print | `CardService::pdfAvailable` |
| S-01 Logo | 9 | Placeholder box until a logo is supplied | `ORG_LOGO` |
| C-16 Rejection reason | 8 | Required; stored in the status history and sent to the applicant | `eams.membership.rejection_reason_required` |
| C-21 Approval authority | 8 | The assigned Verification Officer (or Super Admin) approves / rejects in one step; documents must be marked verified first (SRS §4.2 order) | `eams.membership.approval_requires_verified_documents`, role grants |
| BD-43 Task assignment | 8 | Only Super Admin assigns (the roadmap permission list has no assign permission); assigning or "Start verification" moves Submitted → Pending Verification; an officer's access ends with the decision | `MemberPolicy::assignVerifier`, `VerificationService` |
| BD-04 Membership ID | 8 | `MEM-000001`, sequential | `EAMS_MEMBERSHIP_ID_PREFIX` |
| BD-45 Start / expiry | 8 | Approval date (India) to start + months − 1 day, inclusive; nothing expires automatically (C-12) | `VerificationService::expiryDate` |
| Fee at approval | 8 | Judged as it stood at submission; a fee later refunded (fully or partly) blocks approval; the membership snapshot stores the amount actually charged | `VerificationService::feeSettled` |
| BD-06 (see also §C) | 8 | §C proposed "admin can reopen" — **not built**: nothing leaves Rejected until the rule is decided | `eams.membership.transitions` |
| C-05 Queue | 8 | General search plus a status filter (Submitted / Pending Verification) only | `VerificationController` |
| Draft privacy | 8 | Administrators cannot open a Draft or its documents before submission | `MemberPolicy::viewDocuments` |
| Payment provider | 7 | Razorpay via `PaymentGatewayInterface` (REST + own HMAC, T-04); off until `RAZORPAY_*` keys are set; production refuses test keys | `config/payments.php`, `ProductionGuard` |
| BD-04 Receipt number | 7 | `RCPT-000001`, sequential (`id_sequences`, row-locked) | `EAMS_RECEIPT_PREFIX`, `ReceiptService` |
| BD-10 Tax / BD-12 settlement | 7 | No tax lines, no convenience fees; settlement not modelled | `ReceiptService`, `PaymentService` |
| BD-11 Refunds | 7 | Never executed through the gateway; an administrator records refunds made in the provider's dashboard; membership status is not changed by a refund | `RefundService` |
| Order expiry / late capture | 7 | Orders expire after 30 minutes (technical default) after a final gateway check; a capture arriving later is recorded as paid; if the same thing was already paid it is flagged for a refund review | `PAYMENT_ORDER_EXPIRY_MINUTES`, `PaymentService` |
| Registration fee → submission | 7 | The registration fee is paid last; once confirmed, the application is submitted automatically (roadmap: Draft → Submitted, payment complete) | `RegistrationFeeHandler` |
| Payment notifications (SRS §13) | 7 | Payment success / failure by Email now; WhatsApp with approved templates in Phase 20 (C-04) | `PaymentSucceeded`, `PaymentFailed` |
| C-08 Receipt PDF | 7 | Receipt PDF is English-only; a payer name in Devanagari is not printed there (shown on the online receipt) | `pdf/receipt.blade.php` |
| T-07 / C-08 PDF engine | 1 | DomPDF, no Hindi text in PDFs | `PdfRenderer` binding |

Security trade-off recorded in Phase 3 (Owner to confirm): registration says "this mobile number or email cannot be used for a new account" when either is taken (no other way to register usefully); login and password reset never reveal whether an account exists. See `SECURITY.md` §10.
