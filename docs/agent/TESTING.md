# Testing

## Commands

Use PHP 8.4. On this machine `php` on PATH may be 8.2, so use `C:\Users\mohta\.laramonster\php\8.4\php.exe`.

- Tests: `php artisan test --compact` (narrow with a path or `--filter=`).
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
