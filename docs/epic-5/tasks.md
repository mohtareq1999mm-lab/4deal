# Epic 5: Payments and invoices

Source: ClickUp, space 4Deal, list "List" (folder hidden). Pulled 2026-12-15. 6 stories, 21 sub-tasks, all status Open, all stories tagged `confirmed`, wave 3, sprint-6. Assignees set 2026-12-16 (below). GitHub: spec #71, tickets #72 to #79 (see [README.md](README.md)). ClickUp rewritten 2026-12-15 and 2026-12-16: epic and story descriptions follow PLAN.md; five sub-tasks renamed (below).

Epic task: [Epic 5: Payments and invoices](https://app.clickup.com/t/123nktk1170), priority high, tags `epic-5`, `wave-3`.

Coupon work moves to Epic 6 (PLAN D1). ClickUp is up to date as of 2026-12-16: epic, story and sub-task descriptions follow PLAN.md, the three E5-05 sub-tasks are renamed, and the sub-task descriptions carry the GitHub ticket.

## Tasks

| Story | Sub-task | ClickUp |
|---|---|---|
| E5-01 | [E5-01 Payment methods](https://app.clickup.com/t/123nktk1188) (story) | 123nktk1188 |
| E5-01 | E5-01-BE Payment methods in settings with id, type and enabled flag; method list API | [123nktk11da](https://app.clickup.com/t/123nktk11da) |
| E5-01 | E5-01-FE Admin screen; method list in the purchase flow | [123nktk11db](https://app.clickup.com/t/123nktk11db) |
| E5-01 | E5-01-UI Method cards and instructions | [123nktk11dc](https://app.clickup.com/t/123nktk11dc) |
| E5-01 | E5-01-TEST Disabled method is not offered; changed account number shows at once | [123nktk11dd](https://app.clickup.com/t/123nktk11dd) |
| E5-02 | [E5-02 Purchase request](https://app.clickup.com/t/123nktk1189) (story) | 123nktk1189 |
| E5-02 | E5-02-BE Purchase request API, proof upload, one pending request per package | [123nktk11de](https://app.clickup.com/t/123nktk11de) |
| E5-02 | E5-02-FE Request flow: package, method, proof; request list and status | [123nktk11df](https://app.clickup.com/t/123nktk11df) |
| E5-02 | E5-02-UI Request screens and status page | [123nktk11dg](https://app.clickup.com/t/123nktk11dg) |
| E5-02 | E5-02-TEST Missing proof blocks submit; second pending request for the same package is refused | [123nktk11dh](https://app.clickup.com/t/123nktk11dh) |
| E5-03 | [E5-03 Admin review of requests](https://app.clickup.com/t/123nktk118a) (story) | 123nktk118a |
| E5-03 | E5-03-BE Request list with filters, approve, reject with reason; Admin notifications API | [123nktk11dj](https://app.clickup.com/t/123nktk11dj) |
| E5-03 | E5-03-FE Review screen with proof viewer | [123nktk11dk](https://app.clickup.com/t/123nktk11dk) |
| E5-03 | E5-03-UI Review screen design | [123nktk11dm](https://app.clickup.com/t/123nktk11dm) |
| E5-03 | E5-03-TEST Proof visible only with the payments permission (security) | [123nktk11dn](https://app.clickup.com/t/123nktk11dn) |
| E5-04 | [E5-04 What approval does](https://app.clickup.com/t/123nktk118b) (story) | 123nktk118b |
| E5-04 | E5-04-BE Approval in one transaction: subscription from frozen terms, invoice, audit; PDF and notification after commit | [123nktk11dp](https://app.clickup.com/t/123nktk11dp) |
| E5-04 | E5-04-TEST A failure in the middle leaves no subscription and no invoice; a PDF failure keeps the approval | [123nktk11dq](https://app.clickup.com/t/123nktk11dq) |
| E5-05 | [E5-05 Rejected payment](https://app.clickup.com/t/123nktk118c) (story) | 123nktk118c |
| E5-05 | E5-05-BE Rejection with reason; owner cancel of a pending request | [123nktk11dr](https://app.clickup.com/t/123nktk11dr) |
| E5-05 | E5-05-FE Show the reason, a new request action and cancel | [123nktk11dt](https://app.clickup.com/t/123nktk11dt) |
| E5-05 | E5-05-TEST A new request works after rejection or cancel; cancel and approve cannot both succeed | [123nktk11du](https://app.clickup.com/t/123nktk11du) |
| E5-06 | [E5-06 Invoice](https://app.clickup.com/t/123nktk118d) (story) | 123nktk118d |
| E5-06 | E5-06-BE Invoice frozen copy, sequential number, PDF with signature image | [123nktk11dv](https://app.clickup.com/t/123nktk11dv) |
| E5-06 | E5-06-FE Invoice list and download | [123nktk11dx](https://app.clickup.com/t/123nktk11dx) |
| E5-06 | E5-06-UI Invoice template in Arabic and English | [123nktk11dy](https://app.clickup.com/t/123nktk11dy) |
| E5-06 | E5-06-TEST Price change after issue does not alter the invoice; Arabic PDF renders correctly; discount line shows | [123nktk11dz](https://app.clickup.com/t/123nktk11dz) |

Assignees (set 2026-12-16, same roles as Epic 4): BE and TEST sub-tasks Mohamed Tareq and Eyad Osama; FE sub-tasks Karim; UI sub-tasks Esraa Mohamed; the epic and the six stories all four.
