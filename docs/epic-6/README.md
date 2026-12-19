# Epic 6: Coupons

ClickUp: [Epic 6: Coupons](https://app.clickup.com/t/123nktk1171) (pulled 2026-12-17). Wave 4, priority P1, teams BE, FE, UI.

Coupons come in batches under a partner, and every code is unique, limited and traceable.

Status: backend built on branch `epic-6` (spec #89, tickets #90 to #95 closed, epic close #96). Decisions D1 to D20 are in [PLAN.md](PLAN.md); what was built, the Epic 5 changes, known limits and open items are in [IMPLEMENTATION.md](IMPLEMENTATION.md). Depends on Epic 5 ([docs/epic-5](../epic-5/README.md)): coupons plug into the payment request, the approval and the invoice. Each story file lists the ClickUp criteria word for word, the criteria as decided and the test cases.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E6-01 | Partners | P1 | sprint-6 | [E6-01-partners.md](E6-01-partners.md) |
| E6-02 | Create a coupon batch | P1 | sprint-7 | [E6-02-create-a-coupon-batch.md](E6-02-create-a-coupon-batch.md) |
| E6-03 | Use a coupon on a purchase | P1 | sprint-7 | [E6-03-use-a-coupon-on-a-purchase.md](E6-03-use-a-coupon-on-a-purchase.md) |
| E6-04 | Reserve, confirm and release | P1 | sprint-7 | [E6-04-reserve-confirm-and-release.md](E6-04-reserve-confirm-and-release.md) |
| E6-05 | Coupon dashboard | P1 | sprint-7 | [E6-05-coupon-dashboard.md](E6-05-coupon-dashboard.md) |
| E6-06 | Full-discount coupons | P1 | sprint-7 | [E6-06-full-discount-coupons.md](E6-06-full-discount-coupons.md) |

All stories: decision status Confirmed. 6 stories, 20 sub-tasks. Assignees and ClickUp links are in [tasks.md](tasks.md).

## GitHub

Spec #89. Tickets, all `ready-for-agent`, sub-issues of #89:

| Ticket | Work | Stories | Blocked by |
|---|---|---|---|
| #90 | Coupons module, partners and permissions | E6-01 | |
| #91 | Coupon batches, code generation, disable, CSV | E6-02 | #90 |
| #92 | Epic 5 columns nullable for requests without a method or proof (D13) | E6-06 | |
| #93 | Coupon on the purchase: check, attempt limit, reserve, confirm, release | E6-03, E6-04 | #91 |
| #94 | Full-discount requests | E6-06 | #92, #93 |
| #95 | Coupon dashboard | E6-05 | #93 |
| #96 | Epic close | all | #90 to #95 |
