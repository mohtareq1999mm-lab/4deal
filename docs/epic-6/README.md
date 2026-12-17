# Epic 6: Coupons

ClickUp: [Epic 6: Coupons](https://app.clickup.com/t/123nktk1171) (pulled 2026-12-17). Wave 4, priority P1, teams BE, FE, UI.

Coupons come in batches under a partner, and every code is unique, limited and traceable.

Status: pulled from ClickUp and grilled 2026-12-17, decisions D1 to D20 in [PLAN.md](PLAN.md); not built yet. Epic 6 needs four Epic 5 columns made nullable (PLAN.md "Depends on Epic 5"), not done until the user confirms. Depends on Epic 5 ([docs/epic-5](../epic-5/README.md)): coupons plug into the payment request, the approval and the invoice, which Epic 5 built with price, discount (always 0) and 	otal already stored. Each story file lists the ClickUp criteria word for word; the section Criteria as decided is filled after the grilling.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E6-06 | Full-discount coupons | P1 | sprint-7 | [E6-06-full-discount-coupons.md](E6-06-full-discount-coupons.md) |

All stories: status Open, decision status Confirmed, tags e/e/ui as listed in each file. 6 stories, 20 sub-tasks. Assignees set 2026-12-17 (see [tasks.md](tasks.md)).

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
