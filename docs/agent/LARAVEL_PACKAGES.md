# Laravel Packages

Versions are from `composer.lock`. State of every package today: installed, not operational, not integration tested (see `TESTING.md`). Publish tags and commands below come from each package's usual setup. Confirm them against `vendor/<package>` docs before running, because major versions change tags.

Check this list before writing custom code. Do not add a package without approval.

## Monitoring and logging

**laravel/pulse 1.11.0.** Live performance dashboard at `/pulse`, stored in your database. Config and migration exist. Needs a worker: `php artisan pulse:check`. The default `viewPulse` gate allows only the `local` environment, so define your own gate before production. Purge old data with `pulse:purge`. Use for slow queries, jobs and requests. Not for error tracking.

**laravel/nightwatch 1.30.6.** Hosted monitoring and alerting from Laravel. Needs an account, `NIGHTWATCH_TOKEN` and its agent process (`php artisan nightwatch:agent`). Use it for production monitoring. Pulse is self-hosted and local, Nightwatch is a paid hosted service. Do not run both for the same purpose without a reason. Tests set `NIGHTWATCH_ENABLED=false`.

**spatie/laravel-activitylog 5.1.5.** Records who did what to which model (an audit trail in the database). Publish its migration and config, then migrate. Use for user-visible history. Not for application logs: use Laravel `Log` for errors and debugging.

## Access and auth

**spatie/laravel-permission 8.5.1.** Roles and permissions. Config and migration exist, but `User` does not use `HasRoles` yet. Add the trait, seed roles, and clear cache with `php artisan permission:cache-reset` after changes. Test with a user per role.

**laravel/socialite 5.33.0.** OAuth login (Google, GitHub and others). Add provider keys to `config/services.php` and `.env`, with a redirect URL. Not for password login.

## Search and cache

**laravel/scout 11.11.0 and meilisearch/meilisearch-php 1.17.0.** Scout is the Laravel layer (the `Searchable` trait on models). Meilisearch is the search server. Both are needed. Set `SCOUT_DRIVER=meilisearch`, `MEILISEARCH_HOST`, `MEILISEARCH_KEY`. Commands: `scout:import`, `scout:flush`, `scout:sync-index-settings`. Needs a running Meilisearch server and a queue worker if `SCOUT_QUEUE` is on. For simple filters, plain Eloquent is enough.

**predis/predis 3.8.0.** Redis client written in PHP. `.env.example` sets `REDIS_CLIENT=phpredis`, which needs the PHP extension. Change it to `predis` if the extension is not installed. Sessions, cache and queue are all `database` today. Moving them to Redis needs a Redis server.

## Data and files

**spatie/laravel-data 4.23.1.** Typed data objects for input and output. It can replace Form Requests plus API Resources. Do not mix both styles for one endpoint. No setup needed.

**maatwebsite/excel 4.0.7.** Import and export spreadsheets. Publish config if you need to change defaults. Queue large exports. Not for plain CSV downloads that `fputcsv` handles.

**intervention/image-laravel 4.1.1.** Resize, crop and convert images. It does not store files or track them on models. For attached files per model, a media library is a separate decision. Needs the GD or Imagick PHP extension (UNKNOWN which is enabled).

**spatie/laravel-backup 10.5.0.** Zips files and dumps the database to a disk. Publish its config, set destinations and notification mail, then schedule `backup:run`, `backup:clean` and `backup:monitor`. Needs the scheduler running (`php artisan schedule:work`, or cron in production). A backup is useful only if you test a restore.

## Tooling

**laravel/mcp 1.3.0.** Build MCP servers in your own app (`routes/ai.php`, `make:mcp-*` commands). Not the same as Boost. Not used yet.

**laravel/tinker 3.2.0.** REPL for debugging. Use tests instead when they cover the behavior.

## Dev tools

`laravel/boost` (see `LARAVEL_BOOST.md`), `larastan/larastan` (PHPStan), `laravel/pint` (style), `laravel/pail` (log tail), `laravel/pao` (agent-friendly test output), `barryvdh/laravel-ide-helper`, `phpunit/phpunit`.

## Known gaps

Laravel 13 support per package is UNKNOWN beyond "Composer resolved it". Nothing here has an integration test yet.
