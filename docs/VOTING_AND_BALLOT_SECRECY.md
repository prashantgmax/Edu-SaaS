# Voting and ballot secrecy (SRS §11, §18 · roadmap Phases 17 and 18)

How EAMS keeps apart **who** voted and **what** was chosen, which traces remain, and what the people who run the server have to do. Written for the development team, the database administrator and the independent audit (SRS §20).

Phase 17 built the services, Phase 18 the pages and the API on top of them. Phase 19 counts: it asks the ballot store for numbers per candidate after the seal (`ResultService`), nothing else.

## 1. Two sides

```
VOTER SIDE (identity known)                    BALLOT SIDE (identity unknown)
app/Services/Voting/Voter                      app/Services/Voting/Ballot
──────────────────────────                     ──────────────────────────────
voter_eligibility   (frozen list)              ballot_options   (public)
voting_sessions     (step-up verified)         ballot_records   (id, election, contest,
voter_participations(voted? when?                                option, integrity hash)
   hashed confirmation reference)              ballot_box_seals (count + digest per contest)

VoterEligibilityService                        AnonymousBallotStore
VotingSessionService                           BallotIntegrity
ParticipationLedger                            BallotBoxSealService
ConfirmationReference

              BallotCastService — the only place where both meet,
              for one database transaction, in memory only
              BallotBoxCheck — compares numbers of both sides
```

- No shared key, no foreign key, no relationship, no common timestamp.
- A class of one side never mentions the other. `VotingArchitectureTest` reads the source code and fails if it does, if any other code touches `ballot_records`, or if a new voting class belongs to neither side.
- `ballot_records` has exactly five columns (`BallotSchemaTest`): a random UUIDv4 from `random_bytes()`, the election, the contest, the option and the integrity hash. No time, no counter.
- The voter side and the reference never reach the ballot side; the choice never reaches the voter side.

## 2. Voting session

1. The member is signed in (Phase 3).
2. A step-up code is sent and verified for this member **and this election** (`StepUpVerificationService`, scope `election`).
3. `VotingSessionService::open` checks: voting is open by server time, the member is on the frozen voter list, the account is the member's own and active, the code was verified in the last 5 minutes and has not opened a session before. Every earlier session of this member and election ends.
4. The session token (256 random bits) is returned once; only its HMAC is stored. The session ends after `VOTING_SESSION_MINUTES` (15), after `VOTING_IDLE_MINUTES` (5) without use, with sign-out or "Leave voting", and never after the voting end.
5. Website: the token is in an encrypted, HttpOnly, SameSite=Strict cookie for the voting pages only. API: the app sends it in `X-Voting-Session`.

Signing in or a code alone is never enough to vote (SRS §11.2).

## 2a. From the ballot to the submission (`VotingFlow`)

| Step | Request | What the server keeps |
|---|---|---|
| Ballot | `GET …/ballot` — all candidates, nothing selected | nothing |
| Confirmation | `POST …/confirm` — choices in the body; the answer shows them and contains the proof `key.signature` | nothing |
| Submission | `POST …/cast` — the same choices and the proof | participation and ballot (§3) |
| References | the answer to the submission | only their hashes |

- The proof is a keyed hash over the choices, the voting session, the election and a random key: what was not shown on the confirmation screen cannot be cast, and the proof does not reveal the choice.
- The random key makes the submission idempotent: the same form sent again (double click, reload, bad connection) finds its own participation and returns the same references; nothing is stored a second time. The references are derived from the key, so they do not have to be kept.
- Both pages answer a POST directly. A redirect would need the choice or the references in the session.
- After a choice the browser loads nothing that depends on it (no photo of the chosen candidate), and the pages have a random size.

## 3. Casting (`BallotCastService::cast`)

Synchronous, one transaction, never queued:

1. The election row is locked (shared). Voting cannot close and the box cannot be sealed until this vote is finished; other votes are not held up.
2. Voting is open — status **and** server time.
3. The member's own active account; the entry on the frozen list is locked, so one member's requests run one after the other.
4. The voting session is valid and belongs to this member, account and election.
5. Every contest belongs to the election, takes one selection (C-10) and is not sealed; every choice is on its ballot. The choice itself is never part of a query: the contest's options are read and compared in PHP.
6. The participation rows are created and locked. Already voted → refused.
7. Participation: voted, time, hashed reference. Ballot: random id, election, contest, option, integrity hash.
8. Voting is **still** open (checked again right before the commit).
9. Commit. Any error → nothing is stored, neither participation nor ballot.

Several contests may come in one submission; they count together or not at all. Contests are independent: the rest can be voted on later (C-11). A contest that is skipped has no participation; there is no abstain vote and no NOTA (C-10).

One vote per contest is ensured three times: the locked participation, the unique key `(election, contest, member)`, and the serialization of one member's requests. Two voters never wait for each other; a deadlock is tried again up to three times, and only if the cast transaction is the outermost one.

**Confirmation reference (C-14, BD-23):** `VOTE-` and 16 characters (80 bits) per contest, made from the random key of the submission with the application key, returned to that submission only. Only its keyed hash is stored, on the participation. It proves that a vote was cast, never which one; it has nothing in common with the ballot.

**Who may vote** is decided by the frozen list alone. A membership lost afterwards does not stop the vote (BD-63, open).

## 4. Sealing and checking

- When the election moves from *Voting Open* to *Voting Closed*, every contest is sealed **in the same transaction** (`ElectionLifecycle` → `BallotBoxSealService`). If sealing fails, the status does not change and the scheduler tries again; no vote is accepted meanwhile, because server time decides.
- Digest: SHA-256 over `ballot-box-v1|election|contest⏎` and one line `id|election|contest|option|integrity_hash⏎` per ballot, **sorted by the random id**. Reproducible from the rows alone; not a chain in the order of casting, which would reveal that order.
- A seal is made once and never changed; a sealed box takes no ballot, whatever the status says.
- Audit: `ballot_box.sealed` with contest, number, digest and algorithm — no choices.
- Integrity hash of a ballot: HMAC-SHA-256 with `VOTING_INTEGRITY_KEY`. Somebody who can write to the database but does not have the key cannot change a ballot unnoticed; the seal finds even somebody who has it.
- After closing, and at any time with `php artisan eams:voting:check-boxes {election}` (numbers only, after closing): ballots = participations, every ballot genuine, seal unbroken. A problem is logged as critical in the `election` channel; voting stays closed.
- Votes per candidate are not counted before the box is closed and sealed (BD-24, `VOTING_LIVE_TALLIES`). Turnout (how many, not who) is available at any time (SRS §14).

## 5. Leakage controls

| Where a choice could leak | Control | Test |
|---|---|---|
| Application logs, audit trail | Nothing in the cast path logs; keys redacted as a safety net | `BallotSecrecyTest`, `VotingArchitectureTest` |
| Query log, query events, debug tools | The ballot is written through the bare connection; no Laravel query or model event exists for it. Telescope, Debugbar, Pulse, Clockwork, Ray: not installed, checked | `BallotSecrecyTest`, `SecrecyCheckTest` |
| Exceptions and error trackers | `BallotStoreFailed` has no message, values or previous exception; `BallotPaper` and all parameters with choices or tokens are opaque in traces and dumps (`SensitiveParameter`) | `BallotSecrecyTest`, `BallotPaperTest` |
| Queue, cache, session, e-mail | Casting is synchronous; `BallotPaper` cannot be serialized; choices are never flashed back to a form | `BallotPaperTest`, `BallotSecrecyTest` |
| MySQL slow query log | `long_query_time` is raised for the one statement | `BallotSecrecyTest` |
| MySQL general log | Must be off; checked, and in production voting does not open otherwise | `SecrecyCheckTest` |
| Order or time of ballots | Random ids, no time, no counter; the primary key orders the rows on disk | `BallotSchemaTest`, `BallotSecrecyTest` |
| Screens, exports, API | No code reads single ballots; only counts and digests leave the store | `VotingArchitectureTest` |
| Addresses, sessions, cookies, flash data | Choices only in POST bodies; no route, redirect or session holds one | `VotingPagesTest`, `VotingApiTest` |
| Browser cache and history | `no-store`; the page is left when the session ends; the confirmation starts empty again | `VotingPagesTest` |
| Access log of the web server | No request after the choice depends on it | `VotingPagesTest` |
| Size of encrypted pages | Random padding | `VotingPagesTest`, `BallotConfirmationTest` |
| Notifications | Given the election only | `VotingNotificationsTest` |
| Vote counts during voting | Refused before the seal | `BallotBoxSealTest` |

## 6. Before every election (administrator and DBA)

`php artisan eams:voting:secrecy-check` reads the database structure and settings (no ballot, no change). **Errors** would reveal choices: in production voting does not open (`elections.blockers.secrecy`). **Warnings** are the hardening steps below; `--strict` fails on them too.

| Step | Why |
|---|---|
| `general_log = OFF`, `binlog_rows_query_log_events = OFF` | Both would record statements with values |
| Binary log: access for the DBA only, encrypted (`binlog_encryption`), kept at most 7 days (`binlog_expire_logs_seconds`) | It holds both sides of every vote in one transaction (§7) |
| `VOTING_INTEGRITY_KEY`: 32 random bytes or more, set once before the first election, never changed, kept apart from the database and its backups | Otherwise `APP_KEY` is used and may never be changed either |
| `zend.exception_ignore_args = On` | No function arguments in error reports |
| `database/sql/ballot_protection.sql` run by the DBA | The database itself refuses to change or delete ballots, seals and participations. MySQL shows triggers only to accounts with the `TRIGGER` privilege: a least-privilege account sees a warning although they exist — let the DBA run the check |
| Least-privilege account: `INSERT, SELECT` only on `ballot_records` | `TRUNCATE` and `DROP` do not run triggers |
| Web server and proxies do not log or cache request and response bodies, cookies or the header `X-Voting-Session`; no content inspection behind TLS | The choice is in the bodies of `…/confirm` and `…/cast` |
| Backups encrypted, few people, documented | They contain both sides |
| Nobody with database access watches the voting live | See §7 |

Phases 36 and 37 repeat this list for the production server.

## 7. Residual risks (for the independent audit)

Both sides are written in one transaction in one database, as the roadmap requires; otherwise a vote could be counted without participation, or the reverse. Somebody with **privileged access to the database server** could therefore try the following. Members, administrators of the application and the application itself cannot.

| Risk | What remains | Countermeasure |
|---|---|---|
| Binary log | The participation and the ballot of one transaction are next to each other | Short retention, encryption, DBA only; after the result is final, `PURGE BINARY LOGS` in the presence of a second person |
| InnoDB row data | Every row carries the number of the transaction that wrote it (`DB_TRX_ID`), readable in the data files or a physical backup | After sealing and checking, rebuild the table (`ALTER TABLE ballot_records ENGINE=InnoDB, ALGORITHM=COPY`) — the rows are copied in the order of their random ids and get new numbers that say nothing about the votes; destroy older physical backups. The digest does not change |
| Undo and redo logs | The same, for a limited time | DBA only; they are overwritten as the server goes on working, so do not keep copies |
| Watching live | Somebody who reads both tables again and again sees a participation and a ballot appear together; `performance_schema` shows locks on options during a vote | No production database access during voting except in an emergency and with two people; every access recorded |
| Replication, snapshots, change data capture | Copies of the binary log or of the disk at short intervals | None on this server during voting, or the same rules apply to them |
| Memory of the web server | A choice is in memory while the request runs | No core dumps, no debugger, no profiler in production |
| Very small or unanimous contests | If 3 people vote and all choose one candidate, the result says how they voted | Cannot be solved technically; to be considered when results are published (Phase 19) |
| Somebody looking over the voter's shoulder, or who has the voter's phone | Remote voting cannot prevent it | "Vote alone" on the start page; code per election; organizational |
| The voter's device or browser is infected | Can see and change what is chosen before it reaches the server | Information for members; independent test (Phase 36) |
| Watching the encrypted connection | Times and sizes are visible; sizes are padded, not hidden | HTTPS with current protocols (Phase 37) |
| Trust in the operator | A modified application could record choices | Independent audit, deployment by two people, signed releases (Phases 36, 37) |

Accepting these risks, or choosing another architecture (for example two separate databases run by two parties, or a verifiable voting protocol), is a decision of the organization and the independent auditor.

## 8. Configuration

| Key | Default | Meaning |
|---|---|---|
| `VOTING_SESSION_MINUTES` | 15 | Length of a voting session |
| `VOTING_IDLE_MINUTES` | 5 | A session that is not used ends earlier |
| `VOTING_CONFIRMATION_EMAIL` | true | Voting Confirmation also by email (BD-67) |
| `VOTING_STARTED_EMAIL` | false | Voting Started also by email (C-04) |
| `WHATSAPP_VOTING_STARTED_TEMPLATE` | empty | Voting Started by WhatsApp (BD-34) |
| `voting.step_up_max_age_minutes` | 5 | Age of the step-up code when a session is opened |
| `voting.reference_length` | 16 | Characters of the confirmation reference (12 to 32) |
| `VOTING_INTEGRITY_KEY` | empty (= `APP_KEY`) | Key of the integrity hashes |
| `VOTING_LIVE_TALLIES` | false | Votes per candidate before the seal (BD-24) |

## 9. Open decisions

C-04 (channels of Voting Started), C-10 (seats, selections), C-11 (submission), C-14 / BD-23 (reference), BD-24 (live tallies), BD-29 (extension after an outage), BD-63 (membership lost after the freeze), BD-64 (one session per member), BD-65 (problem found when the box is sealed), BD-66 (who is told), BD-67 (email confirmation) — interim answers in `SRS_CLARIFICATIONS.md` §E.
