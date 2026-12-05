# Testing

## Commands

Use PHP 8.4. `php` on PATH may be a different version (8.2 on one machine, 8.5 on another), so use `%USERPROFILE%\.laramonster\php\8.4\php.exe` (PHP 8.4.28 here).

- Tests: `php artisan test --compact` runs everything. Narrow with `--testsuite=Unit|Integration|Feature|System|Acceptance`, a path or `--filter=`.
- Static analysis: `vendor/bin/phpstan analyse --memory-limit=1G` (config: `phpstan.neon`, Larastan level 5).
- Style: `vendor/bin/pint --dirty --format agent`. Never use `--test` locally.
- Frontend: `npm run build`.

## CI

`.github/workflows/ci.yml` runs on pushes to `main` and on every PR. Steps: Pint (auto-fixes same-repo PRs, checks otherwise), PHPStan, tests, build, `composer audit`.

## Package states

Treat these as four separate states. Never call a package operational because Composer lists it.

1. Installed: in `composer.lock`.
2. Configured: config, env vars and migrations in place.
3. Operational: required workers, services and schedules running.
4. Integration tested: a test exercises it.

## Rules

- Create tests with `php artisan make:test --phpunit {name}`. Use factories.
- New logic gets a test that fails when it breaks.
- Rerun a test after each change to it.

## Test suites

| Suite | Folder | What it checks |
|---|---|---|
| Unit | `tests/Unit` | One function or class alone, no database or HTTP. |
| Integration | `tests/Integration` | Several parts together, such as models with the database. |
| Feature | `tests/Feature` | One HTTP endpoint or feature end to end. |
| System | `tests/System` | The whole application boots and runs (health, config). |
| Acceptance | `tests/Acceptance` | What a user or the business expects, as a user flow. |

CI runs all five, one after the other, and stops at the first failure. Every new feature gets tests in the suites that fit it.

## Test database (MySQL)

All suites run on MySQL 8 (`phpunit.xml`: `DB_CONNECTION=mysql`, `DB_DATABASE=4deal_testing`). Host, port and credentials come from your `.env`.

Create the database once:

```sql
CREATE DATABASE `4deal_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

CI uses a `mysql:8` service with the same database name.
