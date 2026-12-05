# 0001 Modules per domain

Status: accepted (Epic 1, D-structure)

## Context
Epic 1 and the later epics add many features. Laravel's default folders spread one feature over many places.

## Decision
Code lives in modules at the repository root: `modules/{Identity, Admin, Authorization, Audit, Settings, Notification}`, namespace `Modules\`. Each module has its own service provider, `routes.php` and `config/` folder. Shared rules (API envelope, request id, language, time, queue) live in `app/Support/`. Each module owns everything for its domain: `Models/`, `Services/`, `Repositories/`, `Actions/` (only single-purpose operations), `Database/{Migrations,Factories,Seeders}/`, `Http/`, `Jobs/`, `Mail/`, `Policies/`, `Enums/`, `Events/`, `config/`, `routes.php`. Its provider loads its migrations. Only framework and vendor tables (cache, jobs, pulse) and the root `DatabaseSeeder` stay in `database/`. Tests stay in the five suites as `tests/<Suite>/<Module>/`. Config that reads `.env` stays in `config/`, because `env()` only works there when config is cached.

### Layering (ticket #22)
Every module uses one flow: Controller -> FormRequest -> Service -> Repository -> Model, and API Resources for output.
- **Controller** (`Http/`): validates through a FormRequest, calls one Service, returns a Resource or `ApiResponse`. No query, no business rule, no `DB::`. Route-bound models may be type-hinted and passed on.
- **Service** (`Services/`): business rules, transactions, audit, mail, events. A Service may open a transaction with `DB::transaction` (it owns the unit of work) but runs no query: no Model call, no `DB::table`, no `->save()`. It gets data only through Repository interfaces.
- **Repository** (`Repositories/`): an interface plus an `Eloquent...Repository`, bound in the module provider (`register()`). The only place that runs queries, `->save()`, locks or `DB::table`. A repository may be called from another module's Service through its interface.
- **Actions** (`Actions/`): kept only for single-purpose operations used by several Services (for example `IssueTokens`, `AuditLogger`, `VerifyTurnstile`). They hold no query: they also go through a Repository.
- A System test (`tests/System/ControllerLayeringTest.php`) fails when a class in `modules/*/Http` calls a Model statically or uses `DB::`, and when a class in `modules/*/Services` calls a Model statically (`DB::transaction` is allowed there). Its allow-list is empty.

## Consequences
- Each area stays in one place; later epics add their own module.
- Artisan `make:` commands output is moved into a module by hand.

## Rejected
Laravel default folders only; one module per story.
