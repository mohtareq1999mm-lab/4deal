# Epic 1 (Foundation): Plan

Status: **waiting for confirmation**. No code or dependency changes until this plan is confirmed.

Source: the Epic 1 stories in ClickUp (13 stories, 48 sub-tasks, acceptance criteria confirmed by the PO). The task list is in `docs/epic-1/tasks.md`. The decisions below were settled in a grilling session on 2026-12-02.

## What we build

The base of the platform that every later epic depends on:
- User accounts: register, verify, Google sign-in, sign-in, recovery, account details and suspension.
- Admin accounts: first Admin, invitations, Admin sign-in with email code and backup codes, deactivation.
- Roles and permissions.
- Audit log.
- Admin settings and Terms/Privacy versions.
- Arabic and English.
- Time rules.
- Email sending.
- Scheduler and queue.

## Decisions and why

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Database | MySQL 8 in production and in all tests (local and CI). | Team choice. MySQL supports triggers, which keep the audit log impossible to edit. Testing on the same engine avoids surprises. | PostgreSQL; SQLite for tests. |
| Code structure | Modules per domain in `app/Modules/`: Identity, Admin, Authorization, Audit, Settings, Notification. Shared time, language, queue and API rules go in `app/Support/`. | Each area stays in one place and later epics add their own module. | Laravel default folders only; one module per story. |
| Inside a module | `Actions/`, `Enums/`, `Events/`, `Http/{Controllers,Requests,Resources}/`, `Jobs/`, `Mail/`, `Models/`, `Policies/`, `routes.php`, `<Module>ServiceProvider.php`. Migrations, factories and seeders stay in `database/`. Tests stay in the 5 suites as `tests/<Suite>/<Module>/`. | Artisan `make:` commands, Boost and test discovery keep working with no extra wiring. | Migrations and tests inside each module. |
| Admin vs User | A separate `admins` table with its own guard and routes under `/api/v1/admin`. Roles belong to Admins. | Admin rules differ a lot: a 1-day session, email code and backup codes, no Google, invitations. Separate tables keep these rules from mixing. | One users table with a type column. |
| Sign-in tokens | JWT access tokens from `php-open-source-saver/jwt-auth` (supports Laravel 13), valid 15 minutes. Our own `refresh_tokens` table holds refresh tokens: hashed, rotated on every use, and sent as a secure httpOnly cookie. Users stay signed in 30 days (renewed on use), Admins 1 day (not renewed). | The PO asked for JWT with a revocable refresh token. The package's own refresh cannot revoke one session, so we store refresh tokens ourselves. | Laravel Sanctum; package refresh only. |
| Sign-out within 1 minute | Every request checks the account status and a "tokens valid after" time, cached for at most 60 seconds. Suspending or deactivating updates that time and revokes refresh tokens. | Meets the "fails within 1 minute" rule with one cheap check per request. | 1-minute tokens; blacklisting every token. |
| Roles and permissions | `spatie/laravel-permission` (installed) on the Admin guard. Each module lists its permissions in an enum. A `permissions:sync` command saves them and gives all of them to Super Admin. A test fails if an Admin route has no permission. | Uses an installed package, keeps permission names in code, and the CI check from the story is automatic. | One shared config file of permissions. |
| Audit log | `spatie/laravel-activitylog` (installed), extended with the actor's name and email at that time, actor type, masked old and new values, reason, IP and device. Written in the same database transaction as the action. MySQL triggers block edits and deletes. | Team choice to use the installed package. Triggers meet the "enforced in the database" rule. | Our own audit table. |
| One-time codes | One `verification_codes` table for all five uses: registration, password recovery, Admin sign-in, email change and Admin invitation. Codes are stored hashed with attempts and an expiry. A new code cancels the old one. Send limits use Laravel's RateLimiter. | The same rules (6 digits, 10 minutes, 3 tries, 60 seconds between sends, 3 per hour) live in one tested place. | Cache only; columns per flow. |
| Pending account | A `users` row with status `pending`, `active` or `suspended`. Registration frees an expired pending email or mobile immediately, and a job also cleans them up. | Simple unique indexes. A late cleanup job never blocks a new sign-up. | A separate pending table. |
| CAPTCHA | Cloudflare Turnstile, checked with Laravel's HTTP client. | Free, invisible, no new package. | reCAPTCHA v3; hCaptcha. |
| Common passwords | A local list of the 10,000 most common passwords, plus Laravel's `uncompromised()` check when the internet service answers. If the service is down, the check is skipped and logged. | Works offline and in tests, and is stronger when online. | Only one of the two. |
| Google sign-in | The frontend sends a Google ID token. The backend checks its signature with `firebase/php-jwt` against Google's public keys and identifies the person by the Google user id. | Smoother sign-in for users. The check still happens on the server. | Server redirect flow with Socialite. |
| Settings | Each setting is defined in code with its type, default, limits and permission. A `settings` table stores changed values, read through a cache that is cleared on every change. | Matches the story's limits, permissions and audit rules, and every process sees a change at once. | `spatie/laravel-settings`. |
| Arabic and English content | `spatie/laravel-translatable` stores JSON per field, falling back to Arabic. | Small and well known, with built-in fallback. | Our own cast; separate columns. |
| Email | Resend through its API driver (`resend/resend-php`), with Laravel's built-in failover mailer switching to Google SMTP. Emails are queued, and code emails go on a priority queue. | Laravel recommends API drivers, and failover is built in. | Resend over SMTP. |
| Queue and scheduler | Laravel's built-in failover queue: Redis first, then the database. The scheduler runs every minute. Jobs are safe to run twice and do not overlap. | Built into Laravel 13, no package. | |
| Time | Timestamps are stored in UTC. Business time uses `Africa/Cairo` from one config value. A helper handles "end of the Cairo day" and the monthly cycle. | Rule from E1-08. | |
| API style | FormRequest for input and API Resource for output. Remove `spatie/laravel-data`. | The Laravel default and the project guideline. One way to do it. | `spatie/laravel-data`. |
| Error response | `{"success": false, "code": "auth.invalid_credentials", "message": "<translated>", "errors": {}, "request_id": "<uuid>"}`. Codes never change and live in one enum. | Team choice. Stable codes for the frontend, with translated messages (E1-07). | Laravel's default error shape. |
| Success response | `{"success": true, "data": {...}, "meta": {...}, "message": "...", "request_id": "<uuid>"}`. `meta` and `message` are optional. | Same shape as errors, so the frontend parses one format. **Not confirmed yet.** | Plain Resource JSON. |
| Request id | An incoming `X-Request-Id` is kept if it is a valid UUID, otherwise a new one is generated. It is returned in the body and the header, and added to logs and queued jobs. | Lets support trace one request end to end. **Not confirmed yet.** | Always generate a new one. |
| Language | Comes from `Accept-Language` (Arabic by default), then from the signed-in user's saved language. | Rule from E1-07. | |

## Domain terms

These will go into `GLOSSARY.md`:
- **User:** a public account. Status is pending, active or suspended.
- **Admin:** a dashboard account. Status is active or deactivated. An Admin is never called a "user".
- **Super Admin:** a role, not a separate type of account.
- **Suspend** applies to Users only. **Deactivate** applies to Admins only.
- **Verification code:** a 6-digit one-time email code with a purpose.
- **Backup code:** an Admin's emergency sign-in code.
- **Cairo day:** a calendar day in the Africa/Cairo time zone.
- **Legal document:** the Terms of Use or the Privacy Policy, each with locked versions.

## File architecture

```
app/
  Modules/
    Identity/  Admin/  Authorization/  Audit/  Settings/  Notification/
      Actions/ Enums/ Events/ Http/{Controllers,Requests,Resources}/ Jobs/ Mail/
      Models/ Policies/ routes.php  <Module>ServiceProvider.php
  Support/    API envelope, ErrorCode enum, RequestId, Locale, BusinessTime, queue rules
database/{migrations,factories,seeders}/
tests/{Unit,Integration,Feature,System,Acceptance}/<Module>/
docs/epic-1/   PLAN.md, tasks.md, E1-NN-<slug>.md (one spec per story)
docs/adr/      decision records
GLOSSARY.md
```

Module providers are registered in `bootstrap/providers.php`. Each one loads its `routes.php` under `/api/v1`. Admin routes go under `/api/v1/admin` and need an Admin sign-in.

## Build order

1. Shared foundation: scheduler and queue (E1-13), time (E1-08), and the backend part of language and errors (E1-07).
2. Email sending (E1-09).
3. Roles and permissions (E1-04).
4. First Admin, Admin accounts and Admin sign-in (E1-12 and the Admin part of E1-03).
5. Register and verify (E1-01).
6. User sign-in, sign-out and recovery (E1-03).
7. Sprint 2:
   - Audit log (E1-05), then connect roles and Admin sign-ins to it.
   - Settings (E1-06).
   - Google sign-in (E1-02).
   - Account details (E1-10).
   - Suspend and reactivate (E1-11).

## Steps after confirmation

1. **Docs:**
   - `GLOSSARY.md`.
   - ADRs in `docs/adr/`:
     - 0001 modules per domain
     - 0002 separate admins table and guard
     - 0003 JWT access tokens, own refresh tokens and per-request status check
     - 0004 audit log with activitylog and MySQL triggers
     - 0005 MySQL for tests
     - 0006 response envelope and error codes
   - One spec per story in `docs/epic-1/E1-NN-<slug>.md`. Each spec has the acceptance criteria, decisions, endpoints and tables, and every acceptance point mapped to test cases in the 5 suites.
2. **Dependencies:**
   - Remove `spatie/laravel-data`.
   - Add `php-open-source-saver/jwt-auth`, `firebase/php-jwt`, `spatie/laravel-translatable` and `resend/resend-php`.
   - Publish their configs.
3. **Tests on MySQL:**
   - Point `phpunit.xml` at a MySQL test database.
   - Add a MySQL 8 service to CI.
   - Update `docs/agent/TESTING.md`.
4. **Shared foundation code:**
   - Request id and language middleware.
   - The response envelope and error rendering.
   - The `ErrorCode` enum.
   - Business time zone config and the `BusinessTime` helper.
   - Failover queue and mailer config.
5. **Module skeletons:** the six module folders with their service providers and empty route files. No story logic yet.
6. **Tests for the foundation:**
   - End of a Cairo day, a clock-change day, and the monthly cycle on the 31st.
   - Error envelope shape and request id.
   - Language from the request header.
   - The "Admin route without permission" check.
7. **Close out:**
   - Run Pint, PHPStan and all 5 suites.
   - Update `docs/agent/PROJECT_LOG.md`.
   - Commit after you approve.

After that, each story is built in the order above as its own step, with its own tests.

## How we check it

- All 5 suites pass on local MySQL and in CI.
- PHPStan reports 0 errors and Pint is clean.
- `php artisan route:list --path=api` shows the module routes.
- A wrong URL returns the error shape with a `request_id`. The message is Arabic by default and English with `Accept-Language: en`.

## Open points to confirm

1. The success response shape (above).
2. Request id handling (above).
3. That the next step is docs plus the foundation code only, not all 13 stories at once.
