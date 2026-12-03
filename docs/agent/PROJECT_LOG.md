# Project Log

Running record of what happened in this project. Read this file first in a new session instead of scanning the whole repo.

## Rules for agents

1. Read this file at the start of every session.
2. After every action that changes the project (files, config, dependencies, CI, tooling, ClickUp or GitHub state), append one entry at the bottom before you finish the reply.
3. Entry format: `- YYYY-MM-DD: what changed and why. Files: path, path. Result: what was verified.`
4. Add entries for failed attempts and open problems too. Never edit or delete old entries, except to correct a wrong fact.
5. Do not log secrets.

## Current state

- Stack: Laravel 13.44, PHP 8.4 (needs >= 8.4.1; `php` on PATH may be 8.2, use `C:\Users\mohta\.laramonster\php\8.4\php.exe`).
- Repo: `https://github.com/mohtareq1999mm-lab/4deal`, branch `main`.
- App code: only the stock welcome route and `User`. No API routes yet. Epic 1 plan written and waiting for confirmation: `docs/epic-1/PLAN.md` (read it before Epic 1 work; it holds every architecture decision and why). Build stages for agents: `docs/epic-1/IMPLEMENTATION.md` (run the first unticked stage).
- Planned (not done yet): MySQL 8 for production and tests, modules in `app/Modules/{Identity, Admin, Authorization, Audit, Settings, Notification}` + `app/Support`, separate admins table and guard, JWT (jwt-auth) + own refresh tokens. Dependencies to add after confirmation: jwt-auth, firebase/php-jwt, spatie/laravel-translatable, resend/resend-php; remove spatie/laravel-data.
- Tests: five suites (Unit, Integration, Feature, System, Acceptance), run in CI. See `docs/agent/TESTING.md`.
- Planning source: ClickUp space 4Deal. Epic 1 tasks are in `docs/epic-1/tasks.md`.
- Shared agent rules: `docs/agent/OPERATING_SYSTEM.md`.

## Log

- 2026-11-30: Laravel Boost MCP failed with CONNECTION_CLOSED because `php` on PATH was 8.2. Pointed `.mcp.json` at the PHP 8.4 binary. Files: `.mcp.json`. Result: Boost reconnected.
- 2026-11-30: Ran the Matt Pocock setup. Issue tracker GitHub, default triage labels, single-context domain docs. Files: `docs/agents/*`, `CLAUDE.md`.
- 2026-11-30: Added CI and PHPStan config. CI runs Pint, PHPStan, tests, build and composer audit. Files: `.github/workflows/ci.yml`, `phpstan.neon`. Result: PHPStan 0 errors, tests passed locally.
- 2026-11-30: Wrote the agent operating system docs and linked them from `CLAUDE.md` and `AGENTS.md`. Raised the PHP requirement to `^8.4` and fixed `opencode.json`. Files: `docs/agent/*`, `composer.json`, `composer.lock`, `opencode.json`. Result: committed and pushed.
- 2026-11-30: Added `setup-matt-pocock-skills` to `boost.json` and fixed a trailing comma that made it invalid JSON. Files: `boost.json`.
- 2026-12-01: Installed `dedoc/scramble` for API docs. Files: `composer.json`, `composer.lock`. Result: committed and pushed. Not configured, no API routes yet.
- 2026-12-01: Added the `one` MCP server (`https://mcp.withone.ai/mcp`) to local Claude config. Not committed. Needs login through `/mcp`.
- 2026-12-02: ClickUp MCP hit its daily limit of 100 calls earlier, then worked. Exported Epic 1 (62 tasks) to `docs/epic-1/tasks.md`.
- 2026-12-02: Added a project log (this file) and rules in CLAUDE.md, AGENTS.md and OPERATING_SYSTEM.md. Added Integration, System and Acceptance test suites with one test each; CI now runs all five suites. Files: docs/agent/PROJECT_LOG.md, phpunit.xml, tests/*, .github/workflows/ci.yml, docs/agent/TESTING.md. Result: all five suites, PHPStan and Pint passed locally; CI not run yet.
- 2026-12-02: Added the project-log skill so agents read and update this file. Files: .claude/skills/project-log/SKILL.md, .agents/skills/project-log/SKILL.md. Result: files written; not yet loaded in a new session.
- 2026-12-02: Committed and pushed the test suites, CI change, project log, project-log skill and Epic 1 task export to origin/main. Result: pushed.
- 2026-12-02: Grilled Epic 1 story by story (7 rounds) and settled the architecture: MySQL 8, modules per domain, separate admins, JWT + own refresh tokens, activitylog audit with MySQL triggers, one verification-codes table, Turnstile, Google ID token, own settings registry, translatable, Resend + failover mailer, failover queue, FormRequest + Resources, error envelope with request_id. Files: docs/epic-1/PLAN.md. Result: plan saved, waiting for user confirmation; no code or dependency changes.
- 2026-12-02: Committed and pushed docs/epic-1/PLAN.md and this log update to origin/main. Plan still waiting for confirmation.
- 2026-12-03: Wrote the Epic 1 agent runbook: stages S0-S16 with what to build, tests and a done check for each, plus global rules. Agents run the first unticked stage, tick it, log it and stop. Linked from PLAN.md and tasks.md. Files: docs/epic-1/IMPLEMENTATION.md, docs/epic-1/PLAN.md, docs/epic-1/tasks.md. Result: docs only; no code. Not committed.
- 2026-12-03: Synced Epic 1 docs with the PO review decisions D1-D33 and the 13 ClickUp stories (re-read once; 6 changed on 2026-12-03). PLAN.md: new decision tables (hosting and cookie, queue and cache failover with two workers, trusted proxies, audit protected in app code only with no MySQL triggers, server-made request id, language order, envelopes with pagination and error meta, UTC dates, monthly cycle, refresh grace 20 s, iat check, separate guards, two-step Admin sign-in, HMAC codes, mobile release and "number missing", acceptances table, Admin lists, role safeguards, settings, audit coverage, failed-job alert, test case ids), ADR 0004 renamed and 0007/0008 added, new build order. IMPLEMENTATION.md: stages S0-S16 plus new S5a (audit core) and S5b (settings core and legal documents). tasks.md: stage map, stage per story, "Updated 2026-12-03" on E1-01/03/05/11/12/13. Files: docs/epic-1/PLAN.md, docs/epic-1/IMPLEMENTATION.md, docs/epic-1/tasks.md. Result: docs only, not committed. Open for implementation: (1) storage for uploaded files (invoice signature); (2) PDF tool and the Arabic PDF test (E1-07, Sprint 1); (3) final email sender address and name; (4) email retry count and backoff; (5) confirm configuring Scramble in S16 (installed 2026-12-01, not configured).
- 2026-12-03: Published the Epic 1 spec (to-spec) as GitHub issue #1 with label `ready-for-agent` (label created on GitHub). Agreed test seams: HTTP API (main), BusinessTime unit, failover/alert integration. Result: https://github.com/mohtareq1999mm-lab/4deal/issues/1. Next: /mattpocock-skills:to-tickets.
- 2026-12-03: Published Epic 1 tickets (to-tickets) as 20 GitHub issues #2-#21, sub-issues of #1, label `ready-for-agent`, with native blocked-by edges. Start frontier: #2 docs, #3 prefactor, #5 business time. Order: #2 docs; #3 prefactor; #4 envelope; #5 business time; #6 failover/alerts; #7 audit core; #8 settings core; #9 Admin sign-in; #10 backup codes; #11 roles; #12 invitations; #13 register; #14 user sign-in; #15 recovery; #16 audit endpoint; #17 settings endpoints; #18 Google; #19 account details; #20 suspend; #21 release mobile. Result: verified #1 has 20 sub-issues and blocked-by counts on #9 and #20.
- 2026-12-03: Committed and pushed the Epic 1 docs sync (PLAN.md, IMPLEMENTATION.md, tasks.md) and these log entries to origin/main.
