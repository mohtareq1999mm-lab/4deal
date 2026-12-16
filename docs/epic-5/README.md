# Epic 5: Payments and invoices

ClickUp: [Epic 5: Payments and invoices](https://app.clickup.com/t/123nktk1170) (pulled 2026-12-15). Wave 3, priority P0, teams BE, FE, UI.

Payment is manual: the user pays outside the platform and uploads proof, and the Admin's approval creates the subscription and the invoice in one step.

Status: built and CI green 2026-12-16 (tickets #72 to #79, see [IMPLEMENTATION.md](IMPLEMENTATION.md)); grilled 2026-12-15, decisions D1 to D30 in [PLAN.md](PLAN.md). Depends on Epic 4 ([docs/epic-4](../epic-4/README.md)) and Epic 11 ([docs/epic-11](../epic-11/README.md)). Coupons are out (Epic 6). Each spec lists the criteria as decided. ClickUp rewritten 2026-12-16 (see [tasks.md](tasks.md)).

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E5-01 | Payment methods | P0 | sprint-6 | [E5-01-payment-methods.md](E5-01-payment-methods.md) |
| E5-02 | Purchase request | P0 | sprint-6 | [E5-02-purchase-request.md](E5-02-purchase-request.md) |
| E5-03 | Admin review of requests | P0 | sprint-6 | [E5-03-admin-review-of-requests.md](E5-03-admin-review-of-requests.md) |
| E5-04 | What approval does | P0 | sprint-6 | [E5-04-what-approval-does.md](E5-04-what-approval-does.md) |
| E5-05 | Rejected payment | P0 | sprint-6 | [E5-05-rejected-payment.md](E5-05-rejected-payment.md) |
| E5-06 | Invoice | P0 | sprint-6 | [E5-06-invoice.md](E5-06-invoice.md) |

All stories: status Open, decision status Confirmed, assignees set 2026-12-16 (see [tasks.md](tasks.md)). 6 stories, 21 sub-tasks.

## GitHub

Spec #71 (blocked by Epic 4 spec #60). Tickets, all `ready-for-agent`, sub-issues of #71:

| Ticket | Work | Stories | Blocked by |
|---|---|---|---|
| #72 | `grant` takes frozen package terms (D30, the one approved Epic 4 change) | E5-04 | #63 |
| #73 | Payment methods | E5-01 | |
| #74 | Payment requests with proof and owner cancel | E5-02, E5-05 | #72, #73 |
| #75 | Admin in-app notifications API | E5-03 | |
| #76 | Admin review of payment requests and rejection | E5-03, E5-05 | #74, #75 |
| #77 | Approval in one transaction and the invoice row | E5-04, E5-06 | #76 |
| #78 | Invoice PDF, payment confirmed notification and invoice endpoints | E5-04, E5-06 | #77 |
| #79 | Epic close | all | #72 to #78 |
