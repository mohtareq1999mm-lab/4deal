# Skills

Installed plugin versions (checked with `claude plugin list` on 2026-12-03): caveman 5.1.0, ponytail 5.3.3, mattpocock-skills 1.3.2. Every skill name below was checked against the installed plugin folders (`~/.claude/plugins/cache`) on the same date and exists.

## Caveman

- Modes: `/caveman`, `/ultracave`, `/megacave`. Turn off by saying "stop caveman" or "normal mode". There is no `/stop-caveman`.
- Helpers: `caveman-commit` (commit messages), `caveman-review` (diff review), `caveman-compress` (shrink memory files), `caveman-stats`, `caveman-help`.
- Task overlays: `surgical-patch` (bug fix), `lean-build` (new feature), `investigate-first` (unknown cause), `safe-refactor`, `migration`, `verify-and-stop`.
- Cloud skills (`caveman-setup`, `-discover`, `-optimize`, `-manage`) need Caveman Cloud. Do not use them unless the user has it.
- Text written to files, commits and docs is written in plain prose, not caveman.

## Ponytail

- `/ponytail:ponytail` with levels `lite`, `full` (default), `ultra`.
- Reports only, no code changes: `ponytail-review` (a change), `ponytail-audit` (whole repo), `ponytail-debt` (list `shortcut:` comments), `ponytail-gain`, `ponytail-help`.
- Principle: smallest complete change. Skip features nobody asked for.

## Matt Pocock skills

Invoke by exact installed name. Not every on-disk skill is invocable in every session. Check the skill list first.

| Task | Skills |
|---|---|
| Vague feature | `grill-with-docs`, then `to-spec`, then `implement-spec` |
| Clear small feature | `tdd` |
| Bug | `diagnosing-bugs` |
| Before merging | `code-review`, `pr` |
| Break work into issues | `to-tickets` |
| Terms and decisions | `domain-modeling` |

`implement-spec` always follows `IMPLEMENT_SPEC.md` in this folder. Do not run a full spec workflow for a trivial change. Issue tracker and label config live in `docs/agents/`.

## Selection rule

Pick the lightest combination that fits. Tell the user which skills you chose and why, before non-trivial work.
