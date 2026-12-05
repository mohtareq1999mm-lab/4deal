# 0001 Modules per domain

Status: accepted (Epic 1, D-structure)

## Context
Epic 1 and the later epics add many features. Laravel's default folders spread one feature over many places.

## Decision
Code lives in modules at the repository root: `modules/{Identity, Admin, Authorization, Audit, Settings, Notification}`, namespace `Modules\`. Each module has its own service provider, `routes.php` and `config/` folder. Shared rules (API envelope, request id, language, time, queue) live in `app/Support/`. Each module owns everything for its domain: `Models/`, `Actions/` (services), `Database/{Migrations,Factories,Seeders}/`, `Http/`, `Jobs/`, `Mail/`, `Policies/`, `Enums/`, `Events/`, `config/`, `routes.php`. Its provider loads its migrations. Only framework and vendor tables (cache, jobs, pulse) and the root `DatabaseSeeder` stay in `database/`. Tests stay in the five suites as `tests/<Suite>/<Module>/`. Config that reads `.env` stays in `config/`, because `env()` only works there when config is cached.

## Consequences
- Each area stays in one place; later epics add their own module.
- Artisan `make:` commands output is moved into a module by hand.

## Rejected
Laravel default folders only; one module per story.
