# E4-01 Manage packages

ClickUp: [E4-01 Manage packages](https://app.clickup.com/t/123nktk1180) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want to create packages, so that I can sell more ads and better placement.

## Acceptance criteria (word for word)

1. A package has a name (Arabic required, English optional), a price, a number of ads and a period length.
2. The free allowance is a package with price 0 and the Admin's own numbers.
3. The Admin can stop selling a package without affecting current subscriptions.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-01-BE | [123nktk11ch](https://app.clickup.com/t/123nktk11ch) | Packages API, free package as a price 0 package |
| E4-01-FE | [123nktk11cj](https://app.clickup.com/t/123nktk11cj) | Package management screens and the package list for users |
| E4-01-UI | [123nktk11ck](https://app.clickup.com/t/123nktk11ck) | Package cards and Admin screens |
| E4-01-TEST | [123nktk11cm](https://app.clickup.com/t/123nktk11cm) | Create, edit, stop selling; current subscriptions are unaffected |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-01-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D1, D2, D9, D16, D26, D28 in [PLAN.md](PLAN.md).

- Criterion 2 is replaced: the free allowance is not a package. It stays in the Epic 3 settings, is automatic for every active account, and `free_ad_slots = 0` closes it. `GET /packages` returns paid packages only.
- Fields: name (ar required, en optional), price (whole EGP, at least 1), `ads_count` (at least 1), `period_days` (at least 1), `is_on_sale`, rights (E4-02) and media limits (E4-02).
- Editing a package never changes running subscriptions (values copied at grant). A package is never hard-deleted, only stopped.
- `GET /api/v1/packages` is public: packages on sale, ordered by price then id.
- Permission `packages.manage`. Audit: create, edit, stop selling.
