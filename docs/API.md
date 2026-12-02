# REST API v1

Base path `/api/v1`. JSON only. Built phase by phase; consolidated with an OpenAPI spec in Phase 25. Intended client: the future Android app (SRS §24). There is no admin API.

## Conventions

| Topic | Rule |
|---|---|
| Envelope | Success `{"success": true, "message": "…", "data": …}` · Error `{"success": false, "message": "…", "errors": {"field": ["…"]}}` |
| Auth | `Authorization: Bearer <token>` (Sanctum). Tokens: members only, 7 days |
| Language | `Accept-Language: hi` or `en` (messages and validation errors) |
| Status codes | 200 OK · 201 created · 202 accepted (OTP sent) · 401 unauthenticated · 403 forbidden · 404 · 405 · 422 validation · 429 throttled (+ `Retry-After`) · 500 (no internals) |
| Rate limits | 60/min per user or IP overall; stricter per endpoint (below) |
| Secrets | OTP codes are never returned; destinations are masked |

## Authentication (Phase 3)

| Method & path | Body | Success | Limit |
|---|---|---|---|
| `POST /auth/register` | `name, mobile, email, password, password_confirmation, accept_terms, whatsapp_opt_in?` | **202** `data: {mobile (masked), otp: {channel, destination, expires_in, resend_in}}` | 10/h per IP |
| `POST /auth/send-otp` | `purpose` (`registration` \| `password_reset`), `identifier` | **202** (password_reset: always the same generic message) | 5/min per IP |
| `POST /auth/verify-otp` | `mobile, code, device_name` | **201** `data: {token, token_type, expires_at, user}` — account created | 10/min per IP |
| `POST /auth/login` | `identifier` (mobile or email), `password, device_name` | **200** `data: {token, token_type, expires_at, user}` | 10/min per IP + account throttling |
| `POST /auth/logout` | — (bearer token) | **200** current token revoked | — |
| `POST /auth/forgot-password` | `identifier` | **202** generic message, whether or not the account exists | 10/h per IP |
| `POST /auth/reset-password` | `identifier, code, password, password_confirmation` | **200** password changed; **all tokens revoked** | 10/min per IP |

`user` object: `id, name, email, mobile, locale, mobile_verified, email_verified`.

Errors:
- Wrong credentials → 422 `errors.identifier = ["These credentials do not match our records."]` (also for admin accounts and inactive accounts).
- Wrong/expired OTP → 422 `errors.code`.
- OTP cooldown / daily limit → 429 (+ `Retry-After` for cooldown).

Example:

```http
POST /api/v1/auth/login
Accept: application/json
Accept-Language: hi

{"identifier": "9876543210", "password": "••••••••••", "device_name": "Android"}
```


## Election results (Phase 19)

Public, no token. Only published results exist here.

| Method & path | Success |
|---|---|
| `GET /results` | **200** `[{code, name, result_at}]`, newest first, `meta: {current_page, last_page, total}` |
| `GET /results/{code}` | **200** `{code, name, eligible_voters, posts: [{post, seats, votes_cast, turnout, candidates: [{name, votes, rank, elected, decided_by}]}]}`; `decided_by` is `authorized_decision` for a decided tie, otherwise null. **404** if not published |

## Online voting (Phase 18)

Bearer token of an active member (ability `member`). Every answer is `Cache-Control: no-store`. `{code}` is the election code. Steps marked * need the header `X-Voting-Session`.

| Method & path | Body | Success |
|---|---|---|
| `GET /voting/elections` | — | **200** elections this member can vote in now: `[{code, name, voting_ends_at, contests: [{id, post, voted}]}]` |
| `POST /voting/elections/{code}/code` | — | **202** `otp` (a code for this election is sent) |
| `POST /voting/elections/{code}/session` | `code` | **201** `{voting_session, expires_at, idle_seconds}` — keep the token in memory only |
| `GET /voting/elections/{code}/ballot` * | — | **200** contests still open: `[{contest_id, post, candidates: [{option_id, number, name, …}]}]` |
| `POST /voting/elections/{code}/confirm` * | `choices: [{contest_id, option_id}]`, `padding?` | **200** `{chosen, skipped, confirmation, padding}` — show it to the voter; nothing is stored |
| `POST /voting/elections/{code}/cast` * | the same `choices`, `confirmation`, `padding?` | **201** `{references: [{contest_id, post, reference}]}`; **200** with the same references if the same submission is sent again |

- `confirmation` is valid only for exactly these choices in this voting session. After a timeout send the same request again: it is one vote.
- Never write choices, `confirmation` or the session token to a log, a file or an analytics tool. Send random `padding` (up to 1000 characters) so that the size of the request says nothing.
- Errors carry `errors.reason`: `not_eligible`, `step_up`, `session` (403) · `not_open`, `already_voted`, `nothing_left` (409) · `nothing_chosen`, `invalid_choice`, `not_confirmed`, `multi_selection` (422) · `not_stored` (503, nothing was recorded). Codes: 422 / 429 as in authentication.

## Payment gateway webhook (Phase 7)

`POST /api/webhooks/razorpay` — called by Razorpay, not by apps. Configure this URL and the webhook secret (`RAZORPAY_WEBHOOK_SECRET`) in the Razorpay dashboard; subscribe to `payment.captured`, `payment.authorized`, `payment.failed`, `order.paid` and `refund.*`.

- Authenticated only by `X-Razorpay-Signature` = HMAC-SHA256 of the raw body with the webhook secret (constant-time compare). Invalid → `400`, nothing from the body is stored.
- Idempotent by `X-Razorpay-Event-Id` (unique `payment_webhooks.gateway_event_id`): a repeated event answers `200` and changes nothing.
- No session, no CSRF, rate limit `webhooks` (120 / minute per IP), body ≤ 256 KB.
- Responses: `200 {"ok":true}` processed or duplicate; `400 {"ok":false}` bad signature / body.
