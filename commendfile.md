# Project Commands Reference

> **Note:** On Windows in this environment, use `%USERPROFILE%\.laramonster\php\8.4\php.exe` instead of plain `php` if your `PATH` points to an older/different PHP version.

---

## 1. Initial Setup & Migrations

```bash
# Install PHP dependencies exactly as locked (needed after every pull that changes composer.lock, e.g. mpdf/mpdf for invoice PDFs)
composer install

# Generate the application encryption key (used for HMAC hashing of OTPs, backup codes, and encrypted invitation IDs)
php artisan key:generate

# Generate the JWT signing secret and write it to .env
php artisan jwt:secret

# Run all pending database migrations (including all module migrations)
php artisan migrate

# Wipe the database, re-run all migrations, and run DatabaseSeeder (useful for resetting local test data). Migrations are edited in place during development (no add_/edit_ files), so rebuild any existing database with this command after pulling migration changes. The Epic 2 migrations were folded into the create-table files, so every environment (local, staging, production) must run `php artisan migrate:fresh --seed` once; a plain `migrate` will not apply them.
# WARNING: this deletes every row in the database named in .env. Never run it against a database that holds data you need.
php artisan migrate:fresh --seed

# Link public/storage to storage/app/public so files on the `media` disk are served (needed when MEDIA_USE_R2=false)
php artisan storage:link

# Storage switch: MEDIA_USE_R2=false (default) keeps the `media` disk (public files) and the `private` disk (files only authorised people may open) on this server.
# MEDIA_USE_R2=true points both at Cloudflare R2 using R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_ENDPOINT, R2_BUCKET, R2_PRIVATE_BUCKET and R2_PUBLIC_URL from .env.
# Files already stored on one side are not copied when the switch changes.

# Clear cached config. Run after every .env change, and always before running tests: a stale bootstrap/cache/config.php overrides the test database settings
php artisan config:clear
```

---

## 2. Permissions & First Admin (Required on Deploy)

```bash
# Scan all modules/*/Enums/Permission.php files, register new permissions on the admin guard, give all of them to the super-admin role,
# and give the default roles their fixed permissions (the payments officer role gets payments.* and coupons.view, coupons.manage; the content manager role gets home.edit, pages.edit, pages.publish, only in the run that first creates them; a missing role is skipped with a warning on screen and in the log). Run on every deploy
php artisan permissions:sync

# Create the initial Super Admin account from FIRST_ADMIN_NAME, FIRST_ADMIN_EMAIL, and FIRST_ADMIN_PASSWORD in .env (runs only once when no admin exists)
php artisan admin:create-first

# Give every main category that has none its system Images field (the ad gallery configuration); safe to repeat, run once after deploying ticket #36 on a database that already holds categories
php artisan catalog:ensure-gallery-fields
```

---

## 3. Seeders (Local Testing & Sample Data)

```bash
# Seed reference data (legal documents v1, governorates and sample areas) everywhere. Outside production also seed sample data in this order: Authorization -> Settings -> Admin -> Identity -> Audit -> Catalog -> Ads. In production only the reference data runs; use permissions:sync and admin:create-first instead.
php artisan db:seed

# Seed only sample ads (one per status, for user@4deal.test, in existing leaf categories and areas; never in production; does nothing when any ad exists)
php artisan db:seed --class="Modules\Ads\Database\Seeders\AdsSeeder"

# Seed only permissions and sample Arabic roles
php artisan db:seed --class="Modules\Authorization\Database\Seeders\AuthorizationSeeder"

# Seed only legal documents (published v1 + terms draft v2) and sample settings
php artisan db:seed --class="Modules\Settings\Database\Seeders\SettingsSeeder"

# Seed only sample admin accounts (Super Admin with BACKUP0001..BACKUP0008, Support, Invited, Deactivated)
php artisan db:seed --class="Modules\Admin\Database\Seeders\AdminSeeder"

# Seed only sample user accounts (Active, English, Pending, Suspended, Google-only)
php artisan db:seed --class="Modules\Identity\Database\Seeders\IdentitySeeder"

# Seed only sample audit log entries
php artisan db:seed --class="Modules\Audit\Database\Seeders\AuditSeeder"

# Seed only the 27 Egyptian governorates with sample areas (safe to repeat)
php artisan db:seed --class="Modules\Locations\Database\Seeders\LocationsSeeder"

# Seed only the sample catalog: 3 main categories, subcategories (one branch has three levels), fields of several types with options, a tiny generated PNG per category on the `media` disk, and each main category's system Images field (safe to repeat; run storage:link to see the images)
php artisan db:seed --class="Modules\Catalog\Database\Seeders\CatalogSeeder"
```

---

## 4. Queues & Scheduled Jobs

```bash
# Start the primary queue worker on Redis (processes high-priority emails first, then default queue)
php artisan queue:work redis --queue=high,default

# Start the failover queue worker on Database (processes jobs queued when Redis is unreachable)
php artisan queue:work database --queue=high,default

# Run the Laravel scheduler locally in the foreground (triggers hourly pending-user purge and daily cleanup jobs)
php artisan schedule:work

# Run due scheduled tasks once (used by cron in production: * * * * * php artisan schedule:run)
php artisan schedule:run

# Prune failed jobs older than 30 days (720 hours); also scheduled daily in routes/console.php
php artisan queue:prune-failed --hours=720

# Retry failed jobs (for example after Redis, the mailer or the search engine was down)
php artisan queue:retry all

# Prune expired OneTimePassword records; also scheduled daily in routes/console.php
php artisan model:prune --model="Modules\Identity\Models\OneTimePassword"

# Delete unattached ad uploads older than 24 hours and files of rejected, cancelled or superseded revisions older than 7 days.
# Never touches a file a live ad or an open revision uses. Scheduled daily (00:00, one server) in routes/console.php
php artisan ads:clean-media

# Move live and paused ads past their expiry date to expired. Scheduled daily at 00:05 Africa/Cairo (one server) in routes/console.php
php artisan ads:expire

# Permanently remove ads deleted more than one month ago, with their values, revisions, contact events and files.
# Scheduled daily (00:00, one server) in routes/console.php
php artisan ads:purge

# Hourly and safe to run twice: start due subscriptions, send the 7-day and 1-day reminders, end finished subscriptions and stop their ads,
# then run the choice windows and the grace period of stopped ads. Scheduled hourly (Africa/Cairo, one server) in routes/console.php
php artisan subscriptions:tick

# Ad settings (no command; the Admin changes them with PUT /api/v1/admin/settings/{key}, defaults come from the settings registry): free_ad_slots (default 2, 0 to 100, applies at the next submission), free_ad_duration_days (default 10, 1 to 365, applies to ads published or renewed after the change), free_allowance_renews_monthly (default true, applies immediately)
```

---

## 5. Inspection & API Routes

```bash
# List all registered API routes with their HTTP methods, URIs, controllers, and middleware
php artisan route:list --path=api

# Show configuration values for a specific file (e.g., identity or auth)
php artisan config:show identity

# Check which database the app will use (do this before running tests)
php artisan config:show database.connections.mysql.database
```

---

## 6. Code Quality & Automated Tests

```bash
# Format modified PHP files according to Laravel Pint rules
vendor/bin/pint --dirty --format agent

# Run PHPStan static analysis (level 5) across app/ and modules/
vendor/bin/phpstan analyse --memory-limit=1G

# If PHPStan crashes with 'Undefined constant "Larastan\Larastan\LARAVEL_VERSION"' after package changes, clear its cache once and run it again
vendor/bin/phpstan clear-result-cache

# Run the Unit test suite (pure logic, e.g., BusinessTime, FailedJobAlerter)
php artisan test --compact --testsuite=Unit

# Run the Integration test suite (database, cache, queue, failover)
php artisan test --compact --testsuite=Integration

# Run the Feature test suite (HTTP API endpoints and envelopes)
php artisan test --compact --testsuite=Feature

# Run the System test suite (module providers, route permissions guard, API documentation; takes several minutes)
php artisan test --compact --testsuite=System

# Run the Acceptance test suite (end-to-end story criteria)
php artisan test --compact --testsuite=Acceptance
```

### Safe test runs (never touch the dev database)

The tests run `migrate:fresh`. Always point them at a throwaway database first (PowerShell):

```powershell
php artisan config:clear
$env:DB_HOST='127.0.0.1'; $env:DB_PORT='3284'; $env:DB_DATABASE='test_run'; $env:DB_USERNAME='root'
# The Google sign-in tests need an OpenSSL config file; the PHP install's own one:
$env:OPENSSL_CONF="$env:USERPROFILE\.laramonster\php\8.4\extras\ssl\openssl.cnf"
php artisan config:show database.connections.mysql.database   # must print test_run
php artisan test --compact --testsuite=Unit
```

If `php --ini` shows no loaded `php.ini` (zip or OpenSSL missing), restore the PHP 8.4 install, or point `PHPRC` at a folder that holds a working `php.ini`.

---

## 7. Search engine (Epic 7)

Built in ticket #100: Docker, Scout settings, `ads:reindex`. The `search:check` commands arrive with ticket #102 and are marked below.

```bash
# Start Meilisearch for local development (Docker; port 127.0.0.1:7700, data in the meilisearch-data volume).
# Needs MEILISEARCH_KEY in .env (the master key, at least 16 bytes); .env.example has a local value
docker compose up -d meilisearch

# See whether it is running and healthy
docker compose ps meilisearch

# Restart a hung or unhealthy engine (crashes and reboots restart automatically)
docker compose restart meilisearch

# Give the index its search settings (searchable, filterable and sortable attributes). Run on every deploy and after the
# engine lost its data; ads:reindex below also applies them
php artisan scout:sync-index-settings

# Rebuild the whole search index from the database into a fresh index and swap it in (search stays up meanwhile).
# Run after a restore, after the engine lost its data, or when the index is out of step. An ad saved while it runs
# is picked up at its next save
php artisan ads:reindex

# Search tests run against the real engine on their own index prefix (needs docker compose up -d meilisearch)
php artisan test --compact tests/Integration/Search

# Check the engine once (also scheduled every minute in routes/console.php; emails ALERT_EMAIL when search
# goes down, every 30 minutes while down, and once when back)
php artisan search:check

# Send a test search alert email to ALERT_EMAIL and print the recipient (fails with exit code 1 when ALERT_EMAIL is empty). Run after every deploy
php artisan search:check --test-alert
```

Index updates run on the queue (default connection `failover`), so keep the queue worker running: `php artisan queue:work`. A failed update is retried 5 times with a growing backoff, then lands in `failed_jobs` and sends the failed-job alert.

Production needs `ALERT_EMAIL` set, a working mailer, the scheduler cron (`* * * * * php artisan schedule:run`), `MEILI_ENV=production` with a master key of at least 16 bytes, and `MEILI_MAX_INDEXING_MEMORY`, `MEILI_MAX_INDEXING_THREADS` and `MEILI_MEM_LIMIT` as in `docs/epic-7/PLAN.md` D15.

## 8. Placement and home CMS (Epic 8)

```bash
# Rotate the category-top queues: moves the first ad of a queue to the end when its turn (setting top_of_category_hours) has run,
# and drops ads whose subscription is no longer running. Scheduled every 5 minutes in routes/console.php (one server, no overlap)
php artisan ads:rotate-queues

# Build sitemap.xml (a sitemap index), sitemap-categories.xml and sitemap-ads-N.xml (at most 50000 URLs per file) on the public disk,
# with absolute URLs from FRONTEND_URL. Scheduled daily at 01:00 Africa/Cairo. The frontend domain must serve the files
php artisan sitemap:build
```

Both jobs need the scheduler cron (`* * * * * php artisan schedule:run`). Queue changes reindex the affected ads on the queue worker, so keep `php artisan queue:work` running. `FRONTEND_URL` (read through `config('app.frontend_url')`) must hold the public frontend address; CORS uses the same value. After deploy run `php artisan migrate` (new tables `category_queues`, `home_sections`, `home_placements`, `static_pages`; new ad columns for the queue) and `php artisan permissions:sync`, then `php artisan scout:sync-index-settings` (the index gains `placement_order` as a sortable attribute).

## 9. Reviews and reports (Epic 9)

Planned (`docs/epic-9/PLAN.md` D20); the permissions exist only after Epic 9 is deployed.

After deploy run `php artisan migrate` and then `php artisan permissions:sync`. Sync creates `reviews.moderate`, `reports.handle` and `report_reasons.manage`, gives all three to super-admin, and gives `reviews.moderate` and `reports.handle` to the ads reviewer role `مراجع إعلانات` in that first run only. If that role is missing, sync prints a warning, writes it to the log and still succeeds.

Fresh installs (`AuthorizationSeeder`) already give the ads reviewer role all four: `reviews.moderate`, `reports.handle`, `ads.review` and `ads.suspend`. On an existing install, sync cannot grant `ads.review` and `ads.suspend`, because they already exist. Grant them by hand once, after the sync:

1. Sign in to the Admin panel as Super Admin.
2. Open the Roles screen and select `مراجع إعلانات` (behind it: `GET /api/v1/admin/roles`, then `GET /api/v1/admin/roles/{role}`).
3. Keep every permission already ticked, add `ads.review` and `ads.suspend`, and save (`PUT /api/v1/admin/roles/{role}/permissions`). This call replaces the whole list, so send the old permissions too (for example `users.view`, `settings.view`, `reviews.moderate`, `reports.handle`, `ads.review`, `ads.suspend`). Leaving one out removes it from the role.
4. Do not add `ads.move` or `report_reasons.manage`: they stay with Super Admin only.

Verify afterwards:

- `GET /api/v1/admin/roles/{role}`: `data.permissions` contains `reviews.moderate`, `reports.handle`, `ads.review` and `ads.suspend`.
- Signed in as an Admin who has only `مراجع إعلانات`: `GET /api/v1/admin/me/permissions` lists the same four.
- Optional, read-only SQL (returns 4 rows):

```sql
SELECT p.name FROM roles r
JOIN role_has_permissions rp ON rp.role_id = r.id
JOIN permissions p ON p.id = rp.permission_id
WHERE r.name = 'مراجع إعلانات' AND r.guard_name = 'admin'
  AND p.name IN ('reviews.moderate', 'reports.handle', 'ads.review', 'ads.suspend');
```