# ClickUp to do

Changes that are still to be made in ClickUp (the daily MCP limit is 100 calls, so some wait for the next day).

Rule: when a line here is done in ClickUp, delete the line from this file. When the list is empty, leave only this header and the rule. Agents read this file before any ClickUp work and do the lines first.

- Epic 4 BE and TEST sub-tasks to status `completed` (18 tasks, ids in `docs/epic-4/tasks.md`: E4-01-BE/TEST to E4-09-BE/TEST). One `task.update_many` call with `status_label: completed`.
- Epic 4 (`123nktk116z`), E4-09 (`123nktk2w0p`) and the stories E4-01 to E4-08 to status `in progress` (FE and UI sub-tasks are still open). Ids in `docs/epic-4/tasks.md`.
- Epic 11 sub-tasks: check that the 8 BE and TEST sub-tasks are `completed` (set on 2026-12-15 after Epic 11 closed).
- After the three lines above are done: close GitHub #70 (Epic 4 close) and spec #60 with `gh issue close`, with a comment that points to `docs/epic-4/IMPLEMENTATION.md`.
