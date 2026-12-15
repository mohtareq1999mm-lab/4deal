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
| E4-01-BE | [123nktk11ch](https://app.clickup.com/t/123nktk11ch) | Packages API: Admin create, edit, stop selling; public list of packages on sale |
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

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-01-01 | 2 | Feature | `test_TC_E4_01_01_admin_creates_a_package_with_arabic_name_price_ads_and_period` |
| TC-E4-01-02 | 2 | Feature | `test_TC_E4_01_02_price_ads_count_and_period_below_one_are_refused` |
| TC-E4-01-03 | 1 | Feature | `test_TC_E4_01_03_packages_list_never_contains_a_free_package` |
| TC-E4-01-04 | 3 | Feature | `test_TC_E4_01_04_editing_a_package_does_not_change_a_running_subscription` |
| TC-E4-01-05 | 3 | Feature | `test_TC_E4_01_05_stopped_package_is_hidden_from_the_public_list_and_can_be_put_on_sale_again` |
| TC-E4-01-06 | 3 | Feature | `test_TC_E4_01_06_package_cannot_be_deleted` |
| TC-E4-01-07 | 4 | Feature | `test_TC_E4_01_07_public_list_shows_packages_on_sale_ordered_by_price_then_id` |
| TC-E4-01-08 | 5 | Feature | `test_TC_E4_01_08_admin_without_packages_manage_gets_403` |
| TC-E4-01-09 | 5 | Feature | `test_TC_E4_01_09_create_edit_and_stop_selling_are_audited` |
