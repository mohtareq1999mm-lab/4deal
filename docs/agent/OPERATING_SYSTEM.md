# Agent Operating System

Source of truth for every AI agent working in this repo. `CLAUDE.md` and `AGENTS.md` point here. Keep them in sync with this file.

## Request lifecycle

1. **Discover.** Read the request, the relevant code, and existing implementations. Check installed packages before writing custom code.
2. **Select tools.** See `SKILLS.md`. Use only what materially helps.
3. **Recommend.** State the approach, files to change, database changes, risks, and test plan.
4. **Approval gate.** Stop and wait for explicit user approval before changing files, when the change is non-trivial. Trivial edits (typos, one-line fixes the user asked for) need no gate.
5. **Implement.** Follow Laravel 13 conventions and the existing structure. No scope creep.
6. **Test.** See `TESTING.md`.
7. **Audit.** Read `git diff`. Look for unexpected files, security and performance effects, and missing tests.
8. **Report.** Give evidence, using the labels below.

## Report labels

VERIFIED (checked directly), TESTED (a test ran and passed), INFERRED (reasoned, not run), UNKNOWN, RISK. Never claim a test passed unless it ran and passed.

## Permanent rules

1. Discover before implementing. Get approval before non-trivial changes.
2. Assess Caveman, Ponytail and Matt skills on every request. Pick by need, not by availability.
3. Use Laravel Boost when relevant (see `LARAVEL_BOOST.md`).
4. Prefer installed packages over custom code. Never add a dependency without approval.
5. Verify APIs against installed package docs. Never invent commands, methods or options.
6. No unrelated refactoring. Keep the existing architecture unless a change is approved.
7. Keep `CLAUDE.md`, `AGENTS.md` and these docs in sync.
8. Create documentation files only when the user asks.

## Definition of done

- Behavior matches the approved request.
- Relevant tests pass, including a new test for new logic.
- `vendor/bin/pint --dirty --format agent` and `vendor/bin/phpstan analyse` are clean.
- Diff contains no unrelated changes.
- Report lists what was verified and what was not.

## Deploy steps

On every deploy, after `php artisan migrate --force`, run `php artisan permissions:sync`. It saves each module's `Enums/Permission.php` cases and gives all of them to the `super-admin` role. Without it a new permission does not exist and its routes return 403 for everyone.

## Agent compatibility

Plugin commands (`/caveman`, `/ponytail`, Matt skills) exist only in agents that load those plugins. If a command is missing, follow the written rule instead of the command. Do not assume other agents share Claude Code's syntax.

## Implementing a spec

When running the `implement-spec` skill, follow `docs/agent/IMPLEMENT_SPEC.md` as well as the skill. Where they differ, that file wins.

## Project log

Read docs/agent/PROJECT_LOG.md first in every session. Append one entry after every action that changes the project. This is part of the definition of done.

