# Project Commands Reference

> **Note:** On Windows in this environment, use `%USERPROFILE%\.laramonster\php\8.4\php.exe` instead of plain `php` if your `PATH` points to an older/different PHP version.

---

## 1. Initial Setup & Migrations

```bash
# Generate the application encryption key (used for HMAC hashing of OTPs, backup codes, and encrypted invitation IDs)
php artisan key:generate

# Generate the JWT signing secret and write it to .env
php artisan jwt:secret

# Run all pending database migrations (including all module migrations)
php artisan migrate

# Wipe the database, re-run all migrations, and run DatabaseSeeder (useful for resetting local test data). Migrations are edited in place during development (no add_/edit_ files), so rebuild any existing database with this command after pulling migration changes. The Epic 2 migrations were folded into the create-table files, so every environment (local, staging, production) must run `php artisan migrate:fresh --seed` once; a plain `migrate` will not apply them.
php artisan migrate:fresh --seed

# Link public/storage to storage/app/public so files on the `media` disk are served (needed when MEDIA_USE_R2=false)
php artisan storage:link

# Storage switch: MEDIA_USE_R2=false (default) keeps the `media` disk (public files) and the `private` disk (files only authorised people may open) on this server.
# MEDIA_USE_R2=true points both at Cloudflare R2 using R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_ENDPOINT, R2_BUCKET, R2_PRIVATE_BUCKET and R2_PUBLIC_URL from .env.
# Files already stored on one side are not copied when the switch changes.
```

---

## 2. Permissions & First Admin (Required on Deploy)

```bash
# Scan all modules/*/Enums/Permission.php files, register new permissions on the admin guard (including categories.manage from Catalog, locations.manage from Locations, and ads.review, ads.move and ads.suspend from Ads), and assign all of them to the super-admin role (run on every deploy)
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

# Ad settings (no command; the Admin changes them with PUT /api/v1/admin/settings/{key}, defaults come from the settings registry): free_ad_slots (default 2, 0 to 100, applies at the next submission), free_ad_duration_days (default 10, 1 to 365, applies to ads published or renewed after the change), free_allowance_renews_monthly (default true, applies immediately)
```

---

## 5. Inspection & API Routes

```bash
# List all registered API routes with their HTTP methods, URIs, controllers, and middleware
php artisan route:list --path=api

# Show configuration values for a specific file (e.g., identity or auth)
php artisan config:show identity
```

---

## 6. Code Quality & Automated Tests

```bash
# Format modified PHP files according to Laravel Pint rules
vendor/bin/pint --dirty --format agent

# Run PHPStan static analysis (level 5) across app/ and modules/
vendor/bin/phpstan analyse --memory-limit=1G

# Run the Unit test suite (pure logic, e.g., BusinessTime, FailedJobAlerter)
php artisan test --compact --testsuite=Unit

# Run the Integration test suite (database, cache, queue, failover)
php artisan test --compact --testsuite=Integration

# Run the Feature test suite (HTTP API endpoints and envelopes)
php artisan test --compact --testsuite=Feature

# Run the System test suite (module providers, route permissions guard)
php artisan test --compact --testsuite=System

# Run the Acceptance test suite (end-to-end story criteria)
php artisan test --compact --testsuite=Acceptance
```
