# Epic 1 (Foundation): Plan

Status: **waiting for confirmation**. No code or dependency changes until this plan is confirmed.

How to build it, stage by stage: `docs/epic-1/IMPLEMENTATION.md`.

Source: the Epic 1 stories in ClickUp (13 stories, 48 sub-tasks, acceptance criteria confirmed by the PO). The task list is in `docs/epic-1/tasks.md`. Decisions were settled in a grilling session on 2026-12-02 and updated in the PO review on 2026-12-03 (D1 to D33). Six stories changed in ClickUp on 2026-12-03: E1-01, E1-03, E1-05, E1-11, E1-12 and E1-13.

## What we build

The base of the platform that every later epic depends on:
- User accounts: register, verify, Google sign-in, sign-in, recovery, account details, suspension and mobile number release.
- Admin accounts: first Admin, invitations, Admin sign-in with email code and backup codes, deactivation, Admin and user lists.
- Roles and permissions.
- Audit log.
- Admin settings and Terms/Privacy versions.
- Arabic and English.
- Time rules.
- Email sending.
- Scheduler, queue and cache with failover.

## Decisions and why

### Platform and infrastructure

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Hosting (D1) | The frontend is web only and runs on Vercel. The backend is a separate server under the same registrable domain (for example `app.<domain>` and `api.<domain>`). CORS allows only the frontend origin, with credentials. Vercel preview URLs (`*.vercel.app`) are cross-site, so previews need a custom subdomain for the cookie to work. | Same-site subdomains let the refresh cookie use `SameSite=Lax`. | Native app; one shared server. |
| Database | MySQL 8 in production and in all tests (local and CI). | Team choice. Testing on the same engine avoids surprises. | PostgreSQL; SQLite for tests. |
| Code structure | Modules per domain in `modules/`: Identity, Admin, Authorization, Audit, Settings, Notification. Shared time, language, queue and API rules go in `app/Support/`. | Each area stays in one place and later epics add their own module. | Laravel default folders only; one module per story. |
| Inside a module | `Actions/`, `Enums/`, `Events/`, `Http/{Controllers,Requests,Resources}/`, `Jobs/`, `Mail/`, `Models/`, `Policies/`, `routes.php`, `<Module>ServiceProvider.php`. Each module also owns `Database/{Migrations,Factories,Seeders}/`; its provider loads the migrations. Only framework and vendor tables and the root `DatabaseSeeder` stay in `database/`. Tests stay in the 5 suites as `tests/<Suite>/<Module>/`. | Artisan `make:` commands, Boost and test discovery keep working with no extra wiring. | Migrations and tests inside each module. |
| Queue (D2) | Laravel's `failover` queue connection pushes to Redis, then to the database. Two workers run all the time under Supervisor, one per connection, both listening to `high,default`. Code emails go on `high`. The scheduler runs every minute. Jobs are safe to run twice and do not overlap. | A job pushed to the database during a Redis outage is still processed. Built into Laravel 13. | A health check that starts a database worker on demand. |
| Cache (D3) | A `failover` cache store (Redis, then the database) serves the cache, the rate limiter, scheduler and job locks, the settings cache and the account-status cache. | If Redis is down the API keeps working, slower. | Redis only. |
| Trusted proxies (D4) | Trusted proxies are configured so IP limits see the real client IP. | Otherwise every user shares one IP and the "10 code emails per hour per IP" limit blocks everyone. | |
| Audit protection (D5) | `spatie/laravel-activitylog` (installed), extended with the actor's name and email at that time, actor type, masked old and new values, reason, IP and device. Written in the same database transaction as the action. Protected in application code only: the log model throws on update and delete, no route or action changes an entry, and no edit or delete capability is built. Accepted risk: a person with direct database access can still change entries. | PO decision 2026-12-03 (E1-05). | MySQL triggers; database privilege tricks; our own audit table. |
| Time | Timestamps are stored in UTC. Business time uses `Africa/Cairo` from one config value. A helper handles "end of the Cairo day" and the monthly cycle. | Rule from E1-08. | |
| Monthly cycle (D11) | `BusinessTime::monthlyCycle()` counts calendar months from the original `activated_at` day and never chains from the previous date. A cycle starting 31 January ends 28 February (29 in a leap year), then 31 March, 30 April, 31 May. | Chaining would drift to the 28th forever. | Chaining from the previous end date. |

### API behaviour

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| API style | FormRequest for input and API Resource for output. Remove `spatie/laravel-data`. | The Laravel default and the project guideline. One way to do it. | `spatie/laravel-data`. |
| Success response (D8) | `{"success": true, "data": {...}, "meta": {...}, "message": "...", "request_id": "<uuid>"}`. `meta` and `message` are optional. Pagination uses `page` and `per_page` (maximum 100), described in `meta`. Responses with no body use HTTP 204. | Same shape as errors, so the frontend parses one format. Confirmed 2026-12-03. | Plain Resource JSON. |
| Error response (D9) | `{"success": false, "code": "auth.invalid_credentials", "message": "<translated>", "errors": {}, "meta": {...}, "request_id": "<uuid>"}`. `meta` is optional extra data, for example `{"retry_after": 42}` seconds for the resend countdown. Codes never change and live in one enum. | Stable codes for the frontend, with translated messages (E1-07). | Laravel's default error shape. |
| Request id (D6) | The server always generates a new UUID and ignores any incoming `X-Request-Id`. It is returned in the response header and body, and added to logs and queued jobs. The frontend sends nothing. | Lets support trace one request end to end; a client cannot inject ids. Confirmed 2026-12-03. | Keeping a client-sent id. |
| Language (D7) | `Accept-Language` first (`ar` or `en`; anything else becomes `ar`). The signed-in user's saved language is used for emails and jobs that have no request. | Rule from E1-07. | User language overriding the request header. |
| Dates in the API (D10) | The API returns UTC in ISO 8601 (for example `2026-12-03T09:57:00Z`). The frontend shows Cairo time. Date filters (for example in the audit log) accept Cairo calendar dates and the backend converts them. | One format on the wire; Cairo days for people. | Returning Cairo time. |

### Sessions and sign-in

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Admin vs User | A separate `admins` table with its own guard and routes under `/api/v1/admin`. Roles belong to Admins. | Admin rules differ a lot: a 1-day session, email code and backup codes, no Google, invitations. | One users table with a type column. |
| Sign-in tokens | JWT access tokens from `php-open-source-saver/jwt-auth` (supports Laravel 13), valid 15 minutes. Our own `refresh_tokens` table holds refresh tokens, hashed. The refresh cookie is `httpOnly`, `Secure`, `SameSite=Lax`, with its path limited to the refresh endpoints (D1). Users stay signed in 30 days (renewed on use), Admins 1 day (not renewed). | The PO asked for JWT with a revocable refresh token. The package's own refresh cannot revoke one session. | Laravel Sanctum; package refresh only. |
| Refresh rotation (D12) | Each use issues a new refresh token. The previous token still works for 20 seconds after it is replaced. After that, reuse revokes the whole token family. | Two open tabs do not sign the user out (E1-03). | Strict single use. |
| Token validity (D13) | `EnsureAccountActive` accepts a token only if its `iat` is greater than or equal to `tokens_valid_after`, compared in whole seconds. Suspend and deactivate clear the account-status cache at once; the 60-second cache lifetime is only a safety net. | Meets "fails within 1 minute". Signing out everywhere and signing in again in the same second still works. | 1-minute tokens; blacklisting every token. |
| Separate guards (D14) | A user token is refused on admin routes and the reverse. `lock_subject` stays on. | Stops privilege mix-ups between the two account types. | |
| Admin sign-in (D15) | Two steps. Step 1 checks the password and the invisible CAPTCHA and returns a random opaque `challenge_id` (never a token). Step 2 takes the `challenge_id` plus the email code or a backup code, then issues tokens. Admin attempt limits are stricter (3 wrong passwords). | E1-03. No token exists before the second factor. | |
| CAPTCHA (D16) | Cloudflare Turnstile, checked with Laravel's HTTP client, on registration, password recovery and Admin sign-in. | Free, invisible, no new package. | reCAPTCHA v3; hCaptcha. |
| One-time codes (D17) | One `verification_codes` table for all five uses: registration, password recovery, Admin sign-in, email change and Admin invitation. Codes are stored as an HMAC keyed with the application key, with attempts and an expiry. A new code cancels the old one. Send limits use Laravel's RateLimiter. | The same rules (6 digits, 10 minutes, 3 tries, 60 seconds between sends, 3 per hour) live in one tested place. A 6-digit plain hash is easy to brute-force from a leaked table. | Cache only; columns per flow; plain hash. |
| Code email limits (D18) | Registration also has a limit of 10 code emails per hour per IP. | E1-01. Needs trusted proxies (D4). | |
| Password recovery (D19) | Same answer whether or not the account exists. Works for Google-only accounts (that is how they create a first password). Changing or resetting a password revokes the other sessions and sends an email notice. | E1-03, E1-10. | |
| Google-only accounts (D20) | A Google-only account that signs in with mobile and password sees the specific E1-02 message. This is the one deliberate exception to "credentials are incorrect". | E1-02. | |
| Google sign-in | The frontend sends a Google ID token. The backend checks its signature with `firebase/php-jwt` against Google's public keys and identifies the person by the Google user id. Activating a pending account through Google discards its saved password and revokes its sessions (D21). | Smoother sign-in; the check still happens on the server. | Server redirect flow with Socialite. |
| Admin invitation (D22) | The invitation code is valid 10 minutes, with the same code rules. The invited person can request a new code when opening the invitation. | E1-12. | |
| Common passwords | A local list of the 10,000 most common passwords, plus Laravel's `uncompromised()` check when the service answers. If the service is down, the check is skipped and logged. | Works offline and in tests, stronger when online. | Only one of the two. |

### Users and mobile numbers

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Pending account | A `users` row with status `pending`, `active` or `suspended`. A pending account expires after 48 hours. Registration frees an expired pending email or mobile immediately, and a job also cleans them up. | Simple unique indexes. A late cleanup job never blocks a new sign-up. | A separate pending table. |
| Mobile number (D23) | Unique, not verified, a secondary sign-in method. `users.mobile` is nullable (MySQL allows several NULLs in a unique index). Arabic-Indic digits are refused with a message that English digits are required. | E1-01. | Converting Arabic digits. |
| Releasing a number (D24) | Permission `users.release_mobile` removes the number; the Admin never types one. The user gets an email and a `MobileReleased` event is raised. The account is then in the "number missing" state, the same state as a new Google user. The state is built once, as a policy or helper. Epic 1 provides the nullable column and the helper; the ad check and the in-app notice belong to the ads epic. | E1-01, E1-02. | |
| Users table and acceptances (D25) | `users` gets `activated_at`. Terms and Privacy acceptances go in their own table: user, document, version, time and language shown, for both documents. | E1-01, E1-06. | Columns on `users`. |
| Admin lists (D26) | A users list (permission `users.view`: search by email or mobile, filter by status, account details) with suspend, reactivate and release mobile. An Admins list (name, email, status, roles). | E1-11, E1-12. | |

### Roles, settings, audit

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Roles and permissions (D27) | `spatie/laravel-permission` (installed) on the Admin guard. Each module lists its permissions in an enum. A `permissions:sync` command saves them, gives all of them to Super Admin, and runs on every deploy. A test fails if an Admin route has no permission. Safeguards: nobody edits their own roles, nobody grants a permission they do not hold, the last Super Admin cannot be removed or demoted, and managing roles is its own permission. An endpoint returns the signed-in Admin's permission list. | Uses an installed package and keeps permission names in code (E1-04). | One shared config file of permissions. |
| Settings (D28) | Each Release 1 setting is defined in code with its type, default, limits and permission, as listed in E1-06. A `settings` table stores changed values, read through the failover cache and cleared on every change. Includes the Google sign-in and new registrations kill switches, an email alert to all Super Admins when payment method details change, a public read endpoint for the limits the frontend needs, and the invoice signature image (PNG or JPG only, no SVG). Limits for codes, attempts and IP addresses stay in code or `.env`. | E1-06. Every process sees a change at once. | `spatie/laravel-settings`. |
| Audit coverage (D29) | Admin sign-in failures and successes, backup code use, role changes and deletions, releasing a mobile number, Terms and Privacy publishing, setting changes, suspend and reactivate, Admin invitations and deactivations. Values show Arabic field names. Emails and mobile numbers are partly masked (for example `a***@gmail.com`); secrets are never stored. | E1-05 coverage for the actions that exist in Epic 1. | |
| Arabic and English content | `spatie/laravel-translatable` stores JSON per field, falling back to Arabic. Arabic is required on Admin content. | Small and well known, with built-in fallback. | Our own cast; separate columns. |

### Email, alerts, jobs

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Email (D31) | Resend through its API driver (`resend/resend-php`), with Laravel's failover mailer switching to Google SMTP. Mailables are queued and retry automatically with backoff. Code emails go on `high`. The sender name and address come from `.env` (default `no-reply@<domain>`, name "4Deal"). | Laravel recommends API drivers, and failover is built in. | Resend over SMTP. |
| Failed-job alert (D30) | The first failure alerts at once. After that, one summary at most every 2 hours. After 4 alert emails the alerts stop. The counter resets after 1 hour without failures. The alert email is sent without the queue, to `ALERT_EMAIL` from `.env`. | E1-13. Alerts must arrive even when the queue is broken, without flooding. | |

### Tests and traceability

| Topic | Decision | Why |
|---|---|---|
| Test case ids (D32) | Every acceptance criterion gets an id `TC-E1-nn-nn`, matching the ClickUp TEST sub-tasks. Each automated test name carries its id. Cases that only a person can do (for example delivery to real Gmail, Outlook and Yahoo mailboxes) are marked "manual". ClickUp requires a peer tester who is not the author, and evidence attached. | Traceability from story to test. |
| Extra cases (D33) | Two registrations with the same email or mobile at the same moment (clean error, not a 500); a user token on an admin route and the reverse; a refresh token used twice within and after the 20-second grace; sign out everywhere and sign in again in the same second; the cycle on the 31st; the `users.release_mobile` flow; the "number missing" state; the Google-only message; the alert counter reset. | Edge cases found in review. |

## Domain terms

These will go into `GLOSSARY.md`:
- **User:** a public account. Status is pending, active or suspended.
- **Admin:** a dashboard account. Status is active or deactivated. An Admin is never called a "user".
- **Super Admin:** a role, not a separate type of account.
- **Suspend** applies to Users only. **Deactivate** applies to Admins only.
- **Verification code:** a 6-digit one-time email code with a purpose.
- **Backup code:** an Admin's emergency sign-in code.
- **Release (a mobile number):** an Admin action that removes a number from a User's account.
- **Number missing:** a User with no mobile number, after a release or a Google sign-up.
- **Cairo day:** a calendar day in the Africa/Cairo time zone.
- **Legal document:** the Terms of Use or the Privacy Policy, each with locked versions.

## File architecture

```
app/
  Modules/
    Identity/  Admin/  Authorization/  Audit/  Settings/  Notification/
      Actions/ Enums/ Events/ Http/{Controllers,Requests,Resources}/ Jobs/ Mail/
      Models/ Policies/ routes.php  <Module>ServiceProvider.php
  Support/    API envelope, ErrorCode enum, RequestId, Locale, BusinessTime, queue and alert rules
database/{migrations,factories,seeders}/
tests/{Unit,Integration,Feature,System,Acceptance}/<Module>/
docs/epic-1/   PLAN.md, IMPLEMENTATION.md, tasks.md, E1-NN-<slug>.md (one spec per story, written in S1)
docs/adr/      decision records (written in S1)
GLOSSARY.md    (written in S1)
```

Module providers are registered in `bootstrap/providers.php`. Each one loads its `routes.php` under `/api/v1`. Admin routes go under `/api/v1/admin` and need an Admin sign-in.

## Build order

The stages are described in `IMPLEMENTATION.md`.

1. S0 Confirm the plan.
2. S1 Domain docs and 13 specs with `TC-` ids.
3. S2 Dependencies.
4. S3 Tests on MySQL.
5. S4 Shared foundation (E1-13, E1-08, E1-07 BE): queue and cache failover, trusted proxies, request id, language, envelopes, dates, monthly cycle, failed-job alert, mail config.
6. S5 Module skeletons.
7. S5a Audit core (E1-05 mechanism, no screen).
8. S5b Settings core and legal documents (E1-06 base).
9. S6 Email (E1-09).
10. S7 Roles and permissions (E1-04).
11. S8 First Admin, Admin accounts and Admin sign-in (E1-12, Admin part of E1-03).
12. S9 Register and verify (E1-01).
13. S10 User sign-in, sign-out and recovery (E1-03).
14. S11 Audit wiring and the audit endpoint (E1-05).
15. S12 Settings and legal editing endpoints (E1-06).
16. S13 Sign in with Google (E1-02).
17. S14 Account details (E1-10).
18. S15 Suspend, reactivate, release mobile, users list (E1-11, part of E1-01).
19. S16 Epic close.

## Steps after confirmation

1. **Docs:**
   - `GLOSSARY.md`.
   - ADRs in `docs/adr/`:
     - 0001 modules per domain
     - 0002 separate admins table and guard
     - 0003 JWT access tokens, own refresh tokens and per-request status check
     - 0004 audit log with activitylog (`0004-audit-activitylog.md`, application-only protection)
     - 0005 MySQL for tests
     - 0006 response envelope and error codes
     - 0007 hosting and cookie sessions (`0007-hosting-and-cookie-sessions.md`)
     - 0008 queue and cache failover (`0008-queue-and-cache-failover.md`)
   - One spec per story in `docs/epic-1/E1-NN-<slug>.md`, with `TC-E1-nn-nn` test case ids.
2. **Dependencies:**
   - Remove `spatie/laravel-data`.
   - Add `php-open-source-saver/jwt-auth`, `firebase/php-jwt`, `spatie/laravel-translatable` and `resend/resend-php`.
   - Publish their configs.
3. **Tests on MySQL:**
   - Point `phpunit.xml` at a MySQL test database.
   - Add a MySQL 8 service to CI.
   - Update `docs/agent/TESTING.md`.
4. **Shared foundation, module skeletons and the stories**, in the build order above.

Each stage is its own step, with its own tests, and stops for review.

## How we check it

- All 5 suites pass on local MySQL and in CI.
- PHPStan reports 0 errors and Pint is clean.
- `php artisan route:list --path=api` shows the module routes.
- A wrong URL returns the error shape with a server-made `request_id`. The message is Arabic by default and English with `Accept-Language: en`.

## Open for implementation

Ask the backend owner at implementation time. Do not invent answers.

1. Where uploaded files (the invoice signature image) are stored.
2. Which PDF tool is used for invoices, and the Arabic test required by E1-07 in Sprint 1.
3. The final sender address and name for emails.
4. Retry count and backoff values for queued emails.
5. Scramble for S16: `dedoc/scramble` was installed on 2026-12-01 (see the project log) but is not configured. Confirm it should be configured in S16.
