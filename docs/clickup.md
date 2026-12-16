# ClickUp to do

Changes that are still to be made in ClickUp (the daily MCP limit is 100 calls, so some wait for the next day).

Rule: when a line here is done in ClickUp, delete the line from this file. When the list is empty, leave only this header and the rule. Agents read this file before any ClickUp work and do the lines first.

- Epic 4 BE and TEST sub-tasks to status `completed` (18 tasks, ids in `docs/epic-4/tasks.md`: E4-01-BE/TEST to E4-09-BE/TEST). One `task.update_many` call with `status_label: completed`.
- Epic 4 (`123nktk116z`), E4-09 (`123nktk2w0p`) and the stories E4-01 to E4-08 to status `in progress` (FE and UI sub-tasks are still open). Ids in `docs/epic-4/tasks.md`.
- Epic 11 sub-tasks: check that the 8 BE and TEST sub-tasks are `completed` (set on 2026-12-15 after Epic 11 closed).
- Epic 5 (`123nktk1170`) description: replace "GitHub spec and tickets: not created yet." with spec #71 and the ticket table #72 to #79 with blockers (copy from `docs/epic-5/README.md` on branch `epic-5-plan`).
- Rename E5-05-BE (`123nktk11dr`) to "E5-05-BE Rejection with reason; owner cancel of a pending request".
- Rename E5-05-FE (`123nktk11dt`) to "E5-05-FE Show the reason, a new request action and cancel".
- Rename E5-05-TEST (`123nktk11du`) to "E5-05-TEST A new request works after rejection or cancel; cancel and approve cannot both succeed".
- Epic 5 story descriptions: re-send the full current text with a "GitHub:" line added. E5-01 (`123nktk1188`): #73 (TC-E5-01-08 in #74). E5-02 (`123nktk1189`): #74 (TC-E5-02-13 in #76). E5-03 (`123nktk118a`): #75, #76. E5-04 (`123nktk118b`): #72, #77, #78. E5-05 (`123nktk118c`): #74 cancel, #76 reject. E5-06 (`123nktk118d`): #77, #78. Source: `docs/epic-5/E5-0*.md` on `epic-5-plan`.
- Epic 5 sub-task descriptions (21, ids `123nktk11da` to `123nktk11dz` in `docs/epic-5/tasks.md` on `epic-5-plan`): replace the old "Work:" text with the decided work from the story files, drop coupon wording (D1), add the GitHub ticket. One `clickup_update_task` per task.
- Epic 5 assignees by role, like Epic 4 (`task.update_many` with `assignee_changes.add`): BE and TEST sub-tasks Mohamed Tareq (93761881) and Eyad Osama (112578148); FE sub-tasks Karim (112647979); UI sub-tasks Esraa Mohamed (112647988); epic and six stories all four.
- After the Epic 5 lines above are done: on branch `epic-5-plan` (worktree `4deal-epic-5-plan`) remove the "Still to rename in ClickUp" note in `docs/epic-5/tasks.md` and the README status line, add the assignees line to `tasks.md`, log it, commit and push.
- Epic 4 and Epic 11 descriptions: add one line that the code is merged to `dev` (PR #80) and `main` (PR #81) on 2026-12-16, and that Epic 3 (PR #52) is on `main` too. Epic 11 and Epic 4 spec links should point to `main`.
