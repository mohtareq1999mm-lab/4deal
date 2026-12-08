# Epic 1: Implementation runbook

This file tells an agent how to build Epic 1 from start to finish. `PLAN.md` explains what we decided and why (decisions D1 to D33). This file says what to build, in what order, and how to prove each stage is done.

## How to use this file

1. Read `docs/agent/PROJECT_LOG.md`, then `docs/epic-1/PLAN.md`, then this file. Do not scan the whole project.
2. Find the first stage below whose box is not ticked (`[ ]`).
3. Read that stage's spec in `docs/epic-1/E1-NN-*.md`, if one exists (written in S1).
4. Build only that stage. Write tests first, in the right suite folder.
5. Run the stage checks (below), then tick the box (`[x]`) and append an entry to `PROJECT_LOG.md`.
6. Commit with the attribution line. Push only when the user asks.
7. Stop and report to the user. Do one stage per approval.

## Rules for every stage

- **PHP:** use `%USERPROFILE%\.laramonster\php\8.4\php.exe`. Composer: `%USERPROFILE%\.laramonster\bin\composer.phar`. In CI, use plain `php`.
- **New classes:** create them with `php artisan make:<type> --no-interaction`. Then move them into `modules/<Module>/<Folder>/` (namespace `Modules\<Module>`) and fix the namespace. Module-specific config goes in `modules/<Module>/config/`; only env-bound keys stay in `config/` (env() is allowed only there). Migrations, factories and seeders go in `modules/<Module>/Database/{Migrations,Factories,Seeders}` (namespace `Modules\<Module>\Database\...`); the module provider calls `loadMigrationsFrom`. Models, services (Actions), policies and jobs also stay inside the module. Nothing module-specific goes in `app/` or `database/`.
- **Layering (ADR 0001, ticket #22):** Controller (thin: FormRequest, one Service call, Resource or `ApiResponse`) -> `Services/` (rules, transactions, audit, mail; a Service may open `DB::transaction` but runs no query) -> `Repositories/` (interface plus Eloquent class, bound in the module provider; the only code that queries) -> Model. No `Model::where`, `->save()` or `DB::` in a controller; no `Model::where` or `->save()` in a Service (`DB::transaction` is allowed there). `Actions/` stay only for single-purpose operations and also use Repositories. `tests/System/ControllerLayeringTest.php` enforces it for controllers and Services.
- **Docs before code:** run the Boost `search-docs` tool before you use any package or Laravel API.
- **HTTP:** use a FormRequest for input and an API Resource for output.
  - Success: `{success, data, meta?, message?, request_id}`. Pagination uses `page` and `per_page` (maximum 100) in `meta`. Nothing to return: HTTP 200, `data: null`, translated `message` (`ApiResponse::message`).
  - Errors: `{success: false, code, message, errors, meta?, request_id}`, with `code` from the `ErrorCode` enum. `meta` holds extra data such as `retry_after` in seconds.
  - Messages come from `lang/ar` and `lang/en`.
  - Dates go out as UTC ISO 8601 (`2026-12-03T09:57:00Z`). Date filters take Cairo calendar dates.
- **Routes:** each module has its own `routes.php`.
  - Public routes go under `/api/v1`.
  - Admin routes go under `/api/v1/admin` with `auth:admin` and a permission middleware.
- **Time:** store times in UTC. Use `BusinessTime` for any Cairo-day logic.
- **Cache and locks:** use the `failover` cache store. Never call Redis directly.
- **Tests** go in `tests/<Suite>/<Module>/`. Use factories, and run them on MySQL from S3 onward.
  - Unit: pure logic.
  - Integration: DB, cache and queue.
  - Feature: endpoints.
  - System: cross-module and app-wide rules.
  - Acceptance: one test per acceptance criterion of the story.
  - Each test name carries its case id, for example `test_TC_E1_01_03_expired_code_is_refused`. Manual cases are listed in the spec, not automated.
- **Done checks** (all must pass):
  ```
  vendor/bin/pint --dirty --format agent
  vendor/bin/phpstan analyse --memory-limit=1G
  php artisan test --compact --testsuite=Unit
  php artisan test --compact --testsuite=Integration
  php artisan test --compact --testsuite=Feature
  php artisan test --compact --testsuite=System
  php artisan test --compact --testsuite=Acceptance
  ```
- **Dependencies:** add none except those in S2. Ask the user for any other.
- **Open questions:** see "Open for implementation" in `PLAN.md`. Ask the backend owner; do not guess.

## Stage to story map

| Stage | Story |
|---|---|
| S0 to S3 | Setup |
| S4 | E1-13, E1-08, E1-07 (BE) |
| S5 | Setup |
| S5a | E1-05 (core) |
| S5b | E1-06 (core) |
| S6 | E1-09 |
| S7 | E1-04 |
| S8 | E1-12, E1-03 (Admin) |
| S9 | E1-01 |
| S10 | E1-03 (User) |
| S11 | E1-05 |
| S12 | E1-06 |
| S13 | E1-02 |
| S14 | E1-10 |
| S15 | E1-11, E1-01 (release mobile) |
| S16 | Epic close |

## Stages

### [ ] S0 Confirm the plan
- The user confirms `PLAN.md`. The success envelope, the request id and one stage per approval were confirmed on 2026-12-03.
- Done when: the PLAN.md status says "confirmed".

### [x] S1 Domain docs and story specs
- Write `GLOSSARY.md` at the repo root. It holds the terms from PLAN.md and nothing about implementation.
- Write the ADRs in `docs/adr/`:
  - `0001-modules-per-domain.md`
  - `0002-separate-admins.md`
  - `0003-jwt-and-own-refresh-tokens.md`
  - `0004-audit-activitylog.md` (application-only protection, accepted risk of direct database access; D5)
  - `0005-mysql-for-tests.md`
  - `0006-response-envelope-and-error-codes.md`
  - `0007-hosting-and-cookie-sessions.md` (D1)
  - `0008-queue-and-cache-failover.md` (D2, D3)
- Write 13 specs, `docs/epic-1/E1-NN-<slug>.md`. Each spec has these sections:
  - Acceptance criteria, word for word.
  - Endpoints (method, path, request fields, response).
  - Tables and columns.
  - Error codes.
  - Test cases: each criterion gets one or more ids `TC-E1-nn-nn` that match the ClickUp TEST sub-task. For each case, give the suite and the test name. Mark manual cases "manual".
  - Include the extra cases from D33 in the story they belong to.
- Source of the criteria: the ClickUp story descriptions (read once on 2026-12-03). Read each story again only if its ClickUp `date_updated` changed.
- Link each spec from `tasks.md`.
- Done when: 13 specs exist and every criterion has at least one test case id.

### [x] S2 Dependencies
```
composer remove spatie/laravel-data
composer require php-open-source-saver/jwt-auth firebase/php-jwt spatie/laravel-translatable resend/resend-php
php artisan vendor:publish --provider="PHPOpenSourceSaver\JWTAuth\Providers\LaravelServiceProvider"
php artisan jwt:secret --no-interaction
```
- `config/auth.php`: add the guards `api` (driver jwt, provider users) and `admin` (driver jwt, provider admins).
- Set the JWT TTL to 15 minutes. Keep `lock_subject` on (D14).
- Publish the permission and activitylog configs if they are missing.
- Done when: `composer install` is clean, all suites are green, and `composer audit` is clean.

### [x] S3 Tests on MySQL
- `phpunit.xml`: `DB_CONNECTION=mysql`, `DB_DATABASE=4deal_testing`. Remove the SQLite `:memory:` lines.
- `.github/workflows/ci.yml`:
  - Add a `mysql:8` service with a health check.
  - Set the env values `DB_HOST=127.0.0.1`, `DB_DATABASE=4deal_testing`, `DB_USERNAME=root` and `DB_PASSWORD=password`.
- `docs/agent/TESTING.md`: explain how to create the local `4deal_testing` database.
- Done when: all suites are green on local MySQL and CI is green.

### [ ] S4 Shared foundation in `app/Support` (E1-13, E1-08, E1-07 BE)
- **Request id (D6):** `Support/Http/Middleware/RequestId.php` always generates a new UUID and ignores any incoming `X-Request-Id`.
  - It sets the `X-Request-Id` response header and the `Log::withContext`.
  - Queued jobs carry the request id.
- **Language (D7):** `Support/Http/Middleware/SetLocale.php` reads `Accept-Language`: `ar` or `en`, anything else becomes `ar`. Mail and jobs with no request use the user's saved language.
- **API envelope (D8, D9, D10):**
  - `Support/Api/ApiResponse.php` builds success responses, with pagination `meta` and `message()` (200, translated message) for answers with no data.
  - `Support/Api/ErrorCode.php` is the enum of stable codes, each with its HTTP status and translation key.
  - `Support/Api/ApiException.php` carries a code, errors and optional `meta`.
  - Error rendering goes in `bootstrap/app.php` `withExceptions`, for every API error: validation, 401, 403, 404, 405, 429 (with `meta.retry_after`), 500 and ApiException.
  - Dates are serialized as UTC ISO 8601.
- **Trusted proxies (D4):** configure them in `bootstrap/app.php` from an `.env` value, so `$request->ip()` is the real client.
- **CORS (D1):** allow only the frontend origin from `.env`, with credentials.
- **Time (D11):**
  - Add `config('app.business_timezone')`, set to `Africa/Cairo`.
  - `Support/Time/BusinessTime.php` has these methods: `now()`, `endOfDay()`, `startOfDay()`, `fromCairoDate()` and `monthlyCycle()`.
  - `monthlyCycle()` counts months from the original `activated_at` day, never from the previous end. When the day is missing in a month, it uses that month's last day.
- **Queue (D2):** `config/queue.php` gets a `failover` connection: redis, then database. Make `failover` the default.
  - Document the two Supervisor workers in `docs/agent/` (`queue:work redis --queue=high,default` and `queue:work database --queue=high,default`).
  - The failed jobs table exists.
- **Cache (D3):** `config/cache.php` gets a `failover` store: redis, then database. Make it the default, so the rate limiter and locks use it.
- **Failed-job alert (D30):** `Support/Queue/FailedJobAlerter.php`, called from a `JobFailed` listener.
  - The first failure alerts at once. After that, one summary at most every 2 hours. After 4 alert emails it stops. The counter resets after 1 hour with no failures.
  - The counter lives in the cache.
  - Send with `Mail::sendNow` (no queue) to `ALERT_EMAIL` from `.env`.
- **Mail (D31):** `config/mail.php` gets a `failover` mailer: resend, then smtp (Google). The sender comes from `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` (default name "4Deal").
- **Scheduler:** in `routes/console.php`. Jobs are `ShouldBeUnique` or `withoutOverlapping`, and running one twice changes nothing.
- **Tests:**
  - Unit:
    - The end of the Cairo day near midnight.
    - A clock-change day.
    - The cycle from 31 January: 28 February (29 in a leap year), 31 March, 30 April, 31 May.
    - The alert rules: the first alert, the 2-hour summary, the stop after 4, the reset after 1 hour.
  - Feature:
    - An unknown URL returns the envelope with `request_id`, Arabic by default and English with `Accept-Language: en`.
    - An incoming `X-Request-Id` is ignored.
    - `Accept-Language: fr` gives Arabic.
  - Integration:
    - A job run twice changes nothing.
    - A failed job sends the alert without the queue.
    - The cache still works when the redis store throws.
- Done when: the checks pass and a manual `curl /api/v1/nope` shows the envelope.

### [x] S5 Module skeletons
- Make `modules/{Identity,Admin,Authorization,Audit,Settings,Notification}/`. Each gets a `<Module>ServiceProvider.php` and a `routes.php`.
- Register the providers in `bootstrap/providers.php`. Each provider loads its routes with the `api/v1` prefix and the `api` middleware.
- Make only the folders the module needs now. Add the others later as needed.
- Done when: `php artisan route:list --path=api` works and all suites are green.

### [ ] S5a Audit core (E1-05 mechanism, module Audit)
- **AuditLogger action:** wraps activitylog and adds the actor snapshot (id, name, email), actor type (Admin or system job), masked old and new values, reason, IP and device.
  - Emails and mobile numbers are partly masked (`a***@gmail.com`). Secrets (passwords, codes, tokens) are never stored.
  - Values use Arabic field names from the translation files.
- **Transactions:** the caller calls it inside the same `DB::transaction` as the action.
- **Immutable model (D5):** the activity model throws on update and delete. No triggers and no database privileges.
- No endpoint and no screen yet.
- **Tests:**
  - A rolled-back action leaves no entry.
  - Masked fields never show.
  - The model refuses update and delete.
- Done when: the checks pass.

### [ ] S5b Settings core and legal documents (E1-06 base, module Settings)
- **Registry:** `Settings/SettingsRegistry.php` defines each Release 1 setting from E1-06 with its key, type, default, min, max, permission and applies-to rule. This includes the kill switches `google_sign_in_enabled` and `registrations_enabled` (default on).
- **Storage:** the `settings` table holds only changed values. Reads go through the failover cache, which is cleared on write.
- **Legal documents:**
  - Tables: `legal_documents` (terms, privacy) and `legal_document_versions` (AR/EN JSON via translatable, a status of draft or published, and `published_at`).
  - A seeder publishes version 1 of each document.
- **Acceptances (D25):** a `legal_acceptances` table: user, document, version, accepted time, language shown.
- **Tests:**
  - A missing database value returns the default.
  - A changed value is seen by a queued job without a restart.
  - A published version cannot be edited.
- Done when: the checks pass.

### [ ] S6 E1-09 Email sending (module Notification)
- Write queued mailables with automatic retries and backoff. The retry values are open; see PLAN.md.
- Verification-code mail goes on the `high` queue and other mail on `default`.
- Write Blade templates in AR and EN (Admin emails in Arabic only), laid out right to left in Arabic, sent in the recipient's language.
- Put the Resend key, the Google SMTP settings and `ALERT_EMAIL` in `.env.example`, with empty values.
- Write `docs/epic-1/email-dns.md` for the DNS records (SPF, DKIM, DMARC) for both providers.
- Tests:
  - Mail::fake: the right mailable goes on the right queue in the right language.
  - Integration: when the first mailer throws, the failover sends through the second.
  - Manual: delivery to Gmail, Outlook and Yahoo (including Spam), and a check of the daily limits of both providers.
- Done when: the checks pass. The manual cases are listed in the log.

### [x] S7 E1-04 Roles and permissions (module Authorization)
- Each module has a `Enums/Permission.php` with values in `resource.action` form. Display names are in Arabic translation files.
- `Authorization/PermissionRegistry.php` collects every module's enum.
- A `permissions:sync` command creates any missing permissions on the `admin` guard and gives all of them to the `super-admin` role. Add it to the deploy steps in `docs/agent/`.
- Endpoints under `/api/v1/admin`:
  - list, create, update and delete roles (permission `roles.manage`, separate from user management);
  - set the permissions of a role;
  - set the roles of an Admin (several roles allowed);
  - `GET /api/v1/admin/me/permissions` returns the signed-in Admin's permission list.
- **Safeguards (D27):**
  - Nobody edits their own roles.
  - Nobody grants a permission they do not hold.
  - The last Super Admin cannot be removed or demoted.
  - Changes take effect immediately (clear the permission cache).
- Tests:
  - System: every route under `api/v1/admin` has a permission middleware, except an explicit allow-list (sign-in steps).
  - Feature: an Admin without the permission gets 403 with the envelope.
  - Feature: each safeguard is refused.
- Done when: the checks pass.

### [ ] S8 E1-12 First Admin and Admin accounts, plus Admin sign-in (modules Admin and Identity)
- **Tables:** `admins` (status active or deactivated, must_change_password, tokens_valid_after), `admin_backup_codes` (hashed), `one_time_passwords`, `refresh_tokens`.
- **Shared code service (D17):** `Identity/Services/OneTimeCodeService` (uses `OneTimePasswordRepository` and spatie/laravel-one-time-passwords, ADR 0009) handles every code purpose.
  - Codes are stored as an HMAC keyed with the application key.
  - A code has 6 digits, expires after 10 minutes and allows 3 tries.
  - A new code cancels the old one.
  - Sends are limited to 60 seconds apart and 3 per hour per email. When refused, the response has `meta.retry_after`.
- **Refresh tokens (D12):** `Identity/Actions/IssueTokens` and `RevokeTokens`, and `Identity/Services/SessionService::refresh` (rotation), all through `RefreshTokenRepository`.
  - Refresh tokens are hashed and rotated.
  - The previous token still works for 20 seconds after it is replaced. Reuse after that revokes the whole family.
  - The cookie is `httpOnly`, `Secure`, `SameSite=Lax`, with its path limited to the refresh endpoints.
  - An Admin session lasts 1 day and is never extended.
- **Middleware (D13):** `EnsureAccountActive` accepts a token only if its `iat` >= `tokens_valid_after`, comparing whole seconds.
  - Status is cached in the failover cache for at most 60 seconds.
  - Deactivate and suspend clear that cache at once.
- **First Super Admin:** a seeder or command reads `.env` and creates the first Super Admin. It runs only once. The first sign-in forces a new password and creates 8 backup codes.
- **Invitations (D22):** permission `admins.invite`.
  - A code valid 10 minutes is emailed. The invited person can ask for a new code when opening the invitation.
  - The invited person sets a password, then gets backup codes.
- **Deactivation:** revokes the Admin's tokens and clears the status cache. The last active Super Admin cannot be deactivated.
- **Backup codes:** can be regenerated, the old ones stop working, and the new ones are shown once.
- **Admin sign-in (D15, D16):**
  - Step 1 checks the password and Turnstile and returns an opaque `challenge_id` (never a token).
  - Step 2 takes the `challenge_id` plus the email code or a backup code, then issues tokens.
  - 3 wrong passwords lock for 15 minutes, with a separate IP limit.
  - The code step is never skipped when email fails.
- **Admins list (D26):** `GET /api/v1/admin/admins` returns name, email, status and roles.
- **Tests:**
  - The first sign-in forces a password change and creates 8 backup codes.
  - The invitation code rules.
  - The last Super Admin is protected.
  - A deactivated Admin is refused within 1 minute.
  - A used backup code fails a second time.
  - A refresh token used twice within the 20-second grace works, and after it the family is revoked.
  - Sign out everywhere, then sign in again in the same second: the new token works.
  - A user token on an admin route is refused, and an admin token on a user route is refused (D14).
  - Step 2 with a wrong or expired `challenge_id` is refused.
- Done when: the checks pass.

### [x] S9 E1-01 Register and verify (module Identity)
- **Users table:** `status` (pending, active or suspended), `mobile` (+20, unique, nullable), `email` (unique), `locale`, `activated_at`, `tokens_valid_after`.
- **Registration:**
  - Refuse new registrations when the `registrations_enabled` switch is off.
  - Trim and lowercase the email; plus-addressing is accepted.
  - Clean the mobile number: accept it with or without a leading 0, and strip a pasted +20 or 0020. It must be 10 digits starting with 10, 11, 12 or 15. Store it as +20XXXXXXXXXX.
  - Arabic-Indic digits are refused with a message that English digits are required (D23).
  - Password: at least 8 characters, not equal to the mobile number. Check it against the local top-10k list in `storage/app/passwords-top10k.txt` and `Password::uncompromised()`, which fails open and logs.
  - Check Turnstile (D16). Limit code emails to 10 per hour per IP (D18).
  - Registering again with a pending email updates the data, including the password, and sends a new code. An expired pending email or mobile is freed at once.
  - Store the acceptance of both legal documents (D25).
- **Verification:**
  - Codes go through the code service (purpose `registration`).
  - Verifying makes the account active, sets `activated_at` and issues tokens.
- **Purge:** a scheduled job deletes pending users older than 48 hours.
- **"Number missing" state (D24):** `Identity/Policies` or a helper `hasMobile()`, reused by Google sign-up and the release action. The ad check itself belongs to the ads epic.
- **Tests:**
  - A valid code, a wrong code, an expired code, a repeated code, the old code after a resend, and the code burned after 3 tries.
  - A duplicate email or mobile.
  - Two registrations with the same email or mobile at the same moment get a clean error, not a 500.
  - Arabic digits are refused. The CAPTCHA fails (Http::fake). The IP limit is reached.
  - Registration is refused when the switch is off.
- Done when: the checks pass.

### [ ] S10 E1-03 User sign-in, sign-out and recovery (module Identity)
- **Sign-in:** by mobile or email.
  - 5 wrong passwords lock for 15 minutes, with a separate limit per IP.
  - The message is always "credentials are incorrect", except the Google-only message (D20).
  - A suspended account sees its message only after the correct password.
- **Refresh:** a User session lasts 30 days and is extended on each use, with the same rotation and grace as S8.
- **Sign-out:** this device, or all devices (sets `tokens_valid_after`). Sign-out ends the session on the server.
- **Password recovery (D16, D19):**
  - Turnstile, then a code with purpose `password_recovery`. The answer is the same whether or not the account exists.
  - It works for Google-only accounts.
  - The new password is allowed only after a valid code. It revokes the other sessions and sends an email notice.
- Apply `EnsureAccountActive` to User routes.
- **Tests:**
  - The wrong-password limits. Sign-in by mobile and by email.
  - Wrong, expired and reused recovery codes. The same answer for an unknown email.
  - The Google-only message.
  - Sign-out on all devices.
- Done when: the checks pass.

### [ ] S11 E1-05 Audit wiring and audit endpoint (module Audit)
- **Wiring (D29):** connect the AuditLogger from S5a to everything built so far:
  - Admin sign-in success and failure, and backup code use.
  - Role and permission changes, role deletions, and role assignments.
  - Admin invitations and deactivations.
  - Setting changes.
  - Terms and Privacy publishing.
  - Suspend and reactivate, and releasing a mobile number. Connect these when they are built in S15.
- **Endpoint:** `GET /api/v1/admin/audit-logs`, with filters for actor, action, target and date range (Cairo dates, converted to UTC). It needs the `audit.view` permission. Values come back with Arabic field names.
- **Tests:**
  - Each existing action leaves exactly one entry, and a rolled-back action leaves none.
  - Masked fields never show.
  - The audit model refuses update and delete, and no route exists that changes an entry.
  - The date filter uses Cairo days.
- Done when: the checks pass.

### [ ] S12 E1-06 Settings and legal editing endpoints (module Settings)
- **Settings endpoints:** read with `settings.view` and change with `settings.update`.
  - Payment method details need `settings.update_payment_methods`. Every change emails all Super Admins.
  - Each change checks the limits and writes an audit entry.
- **Public endpoint:** `GET /api/v1/settings/public` returns the limits the frontend needs (for example maximum images).
- **Invoice signature image:** PNG or JPG only, with a size limit and no SVG. The storage location is open; see PLAN.md.
- **Legal editing:** edit the draft, then Publish creates a new locked version. Publishing writes an audit entry.
- **Tests:**
  - A changed value changes behavior in a web request and in a queued job.
  - Values outside the limits are refused.
  - The payment method alert email is sent.
  - An SVG upload is refused.
  - A published version cannot be edited.
- Done when: the checks pass.

### [ ] S13 E1-02 Sign in with Google (module Identity)
- **Switch:** refuse Google sign-in when the `google_sign_in_enabled` switch is off.
- **Token check:** `POST /api/v1/auth/google` takes an `id_token`. `firebase/php-jwt` checks it against Google's JWKS (cached), checking `aud`, `iss`, `exp` and `email_verified`.
- **Identity:** the person is identified by `google_sub`. Link to an existing account by verified email.
- **Pending account (D21):** activating a pending account discards its saved password and revokes its sessions.
- **Acceptances:** store them the same way as in S9.
- **New users:** they start in the "number missing" state.
- Admins cannot sign in with Google.
- **Tests:** use the JWKS through Http::fake with a test key. Cover:
  - a new user;
  - an existing verified email;
  - an existing pending account;
  - a bad audience or an expired token;
  - a suspended user;
  - the switch turned off.
- Done when: the checks pass.

### [ ] S14 E1-10 User account details (module Identity)
- **Password change:** needs the current password. It revokes the other sessions and sends a notice.
- **Email change:** a code goes to the new email (purpose `email_change`). The email changes only after the code is verified. A notice goes to the old email.
- **Mobile change:** same format and uniqueness rules as S9. The number is not verified. Adding a number again after a release ends the "number missing" state.
- **Language:** change the language preference.
- **Tests:**
  - Wrong and expired codes. A new email that is already taken.
  - A password change revokes the other sessions.
  - Adding a number after a release.
- Done when: the checks pass.

### [x] S15 E1-11 Suspend, reactivate, release mobile, users list (modules Identity and Admin)
- **Users list (D26):** `GET /api/v1/admin/users` (permission `users.view`). Search by email or mobile, filter by status, and a details endpoint.
- **Suspend and reactivate:** `POST /api/v1/admin/users/{user}/suspend` (`users.suspend`, reason required) and `.../reactivate` (`users.activate`).
  - Suspend revokes the user's refresh tokens, sets `tokens_valid_after` and clears the status cache.
  - Both actions are audited with the reason.
- **Release mobile (D24):** `POST /api/v1/admin/users/{user}/release-mobile` (`users.release_mobile`) works on pending and active accounts.
  - It sets `mobile` to null, emails the user, raises `MobileReleased` and writes an audit entry.
- **Tests:**
  - A suspended user is refused within 1 minute (time travel past the cache).
  - The suspension message appears only after a correct password.
  - A reactivated user can sign in again.
  - The release flow: the number is freed for another registration, the event fires, the email is sent, and the account is in the "number missing" state.
- Done when: the checks pass.

### [ ] S16 Epic close
- All 5 suites are green on MySQL locally and in CI.
- `php artisan route:list --path=api` shows every endpoint from the specs.
- A manual curl confirms the AR/EN envelope.
- Scramble (`dedoc/scramble`) is configured (ticket #23): `/docs/api` and `/docs/api.json` document every `api/v1` route, grouped by module, with the envelope, the `ErrorCode` enum, bearer JWT, the refresh cookie and `Accept-Language`. Open outside production; in production only an Admin with `docs.view` (send the bearer token). Each new controller method needs a PHPDoc summary (a System test fails without it) and may list error codes with `@errors code1 code2`. Still to do here: look at `/docs/api` once with the backend owner (PLAN.md open item 5).
- Record the manual test cases with their evidence in ClickUp. A peer tester who is not the author runs them.
- Tick every story in `tasks.md`. Update "Current state" in `PROJECT_LOG.md`.
- Done when: the user accepts the epic.

## Tickets (GitHub)

Every ticket is built from this file. Each ticket covers the stages below; tick the stage here when the ticket is done. Spec: issue #1.

| Ticket | Title | Stages |
|---|---|---|
| #2 | Domain docs and Epic 1 story specs | S1 |
| #3 | Prefactor: dependency swap, MySQL tests, module skeletons | S2, S3, S5 |
| #4 | Response envelope and request id | S4 (envelope, request id, language) |
| #5 | Business time | S4 (time) |
| #6 | Failover and alerts | S4 (queue, cache, mail, alert, scheduler) |
| #7 | Audit core | S5a |
| #8 | Settings core | S5b |
| #9, #10 | Admin sign-in, backup codes | S8 |
| #11 | Roles | S7 |
| #12 | Invitations | S8 |
| #13 | Register | S9 |
| #14, #15 | User sign-in, recovery | S10 |
| #16 | Audit endpoint | S11 |
| #17 | Settings endpoints | S12 |
| #18 | Google | S13 |
| #19 | Account details | S14 |
| #20 | Suspend | S15 |
| #21 | Release mobile | S15 |

Added on 2026-12-05 (user request): #22 Services and repositories in every module (after #15 to #21), #23 API documentation with Scramble (after #22). New code from #15 on already follows the layering in #22.

Check each ticket's body on GitHub for its exact scope.
