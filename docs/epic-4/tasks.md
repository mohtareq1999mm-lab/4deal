# Epic 4: Packages and subscriptions

Source: ClickUp, space 4Deal, list "List" (folder hidden). Pulled 2026-12-15. 9 stories (E4-09 added 2026-12-15), 29 sub-tasks, all status Open, all stories tagged `confirmed`, wave 3, sprint-5. 39 tasks with the epic. Stale sub-task titles renamed 2026-12-15 to match PLAN.md. GitHub: spec #60, tickets #61 to #70.

Epic task: [Epic 4: Packages and subscriptions](https://app.clickup.com/t/123nktk116z), priority high, tags `epic-4`, `wave-3`. Description: the plan summary and the GitHub ticket list.

Assignees (set 2026-12-15): BE and TEST: Mohamed Tareq, Eyad Osama. FE: Karim. UI: Esraa Mohamed. Stories: all four. Epic 4 waits on [Epic 11](https://app.clickup.com/t/123nktk2w0e).

## Tasks

| Story | Sub-task | ClickUp |
|---|---|---|
| E4-01 | E4-01-BE Packages API: Admin create, edit, stop selling; public list of packages on sale | [123nktk11ch](https://app.clickup.com/t/123nktk11ch) |
| E4-01 | E4-01-FE Package management screens and the package list for users | [123nktk11cj](https://app.clickup.com/t/123nktk11cj) |
| E4-01 | E4-01-UI Package cards and Admin screens | [123nktk11ck](https://app.clickup.com/t/123nktk11ck) |
| E4-01 | E4-01-TEST Create, edit, stop selling; current subscriptions are unaffected | [123nktk11cm](https://app.clickup.com/t/123nktk11cm) |
| E4-02 | E4-02-BE Rights and media limits per package; home page switch per ad | [123nktk11cn](https://app.clickup.com/t/123nktk11cn) |
| E4-02 | E4-02-FE Rights screen in package management | [123nktk11cp](https://app.clickup.com/t/123nktk11cp) |
| E4-02 | E4-02-TEST Rights only under an active subscription; home page limit; media limit order | [123nktk11cq](https://app.clickup.com/t/123nktk11cq) |
| E4-03 | E4-03-BE Restricted flag and the posting check | [123nktk11cr](https://app.clickup.com/t/123nktk11cr) |
| E4-03 | E4-03-FE Lock message when a free user picks a restricted category | [123nktk11ct](https://app.clickup.com/t/123nktk11ct) |
| E4-03 | E4-03-TEST Free user is refused by the API; a package that unlocks it can post | [123nktk11cu](https://app.clickup.com/t/123nktk11cu) |
| E4-04 | E4-04-BE Subscription grant, states, first-ad or day-8 start, end rule, stopping of ads | [123nktk11cv](https://app.clickup.com/t/123nktk11cv) |
| E4-04 | E4-04-FE Subscription status and dates in the dashboard | [123nktk11cw](https://app.clickup.com/t/123nktk11cw) |
| E4-04 | E4-04-TEST Approved but not started, start on first live ad or day 8, end stops every ad | [123nktk11cx](https://app.clickup.com/t/123nktk11cx) |
| E4-05 | E4-05-BE Remaining ads calculated from the subscription's ads | [123nktk11cy](https://app.clickup.com/t/123nktk11cy) |
| E4-05 | E4-05-FE Remaining ads and end date in the dashboard | [123nktk11cz](https://app.clickup.com/t/123nktk11cz) |
| E4-05 | E4-05-TEST Counts stay correct after rejection, pause, deletion and expiry | [123nktk11d0](https://app.clickup.com/t/123nktk11d0) |
| E4-06 | E4-06-BE Move rules: no review, follows the subscription's end, subscription start, free place reopened | [123nktk11d1](https://app.clickup.com/t/123nktk11d1) |
| E4-06 | E4-06-FE Move action with a confirmation step | [123nktk11d2](https://app.clickup.com/t/123nktk11d2) |
| E4-06 | E4-06-UI Confirmation design | [123nktk11d3](https://app.clickup.com/t/123nktk11d3) |
| E4-06 | E4-06-TEST First paid ad starts the subscription; free count never exceeds the Admin's number | [123nktk11d4](https://app.clickup.com/t/123nktk11d4) |
| E4-07 | E4-07-BE Gift subscription with source Admin gift, Admin-set start and end | [123nktk11d5](https://app.clickup.com/t/123nktk11d5) |
| E4-07 | E4-07-FE Gift screen | [123nktk11d6](https://app.clickup.com/t/123nktk11d6) |
| E4-07 | E4-07-TEST No payment request or invoice; no ads before the start; ads stop at the end; audit entry written | [123nktk11d7](https://app.clickup.com/t/123nktk11d7) |
| E4-08 | E4-08-BE Hourly subscriptions job that can safely run twice | [123nktk11d8](https://app.clickup.com/t/123nktk11d8) |
| E4-08 | E4-08-TEST Run twice, run around midnight, run after a missed hour | [123nktk11d9](https://app.clickup.com/t/123nktk11d9) |
| E4-09 | E4-09-BE Grace period, returns after renewal, moves between subscriptions, choice window, free resubmit | [123nktk2w13](https://app.clickup.com/t/123nktk2w13) |
| E4-09 | E4-09-FE Stopped ads list, move and choose screens, free resubmit with warnings | [123nktk2w14](https://app.clickup.com/t/123nktk2w14) |
| E4-09 | E4-09-UI Choice window and warnings design | [123nktk2w15](https://app.clickup.com/t/123nktk2w15) |
| E4-09 | E4-09-TEST Return oldest first, choice window timeout, failed return keeps its clock, free resubmit rules | [123nktk2w16](https://app.clickup.com/t/123nktk2w16) |
