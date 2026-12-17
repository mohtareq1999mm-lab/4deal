# E6-01 Partners

ClickUp: [E6-01 Partners](https://app.clickup.com/t/123nktk118e) (pulled 2026-12-17). Priority: P1. Teams: BE, FE. Sprint: sprint-6. Decision status: Confirmed.

GitHub: not created yet.

User story: As an Admin, I want to manage partners such as KFC, so that I can group coupons by the business I made the deal with.

## Acceptance criteria (word for word)

1. The Admin adds, edits and hides partners.
2. Each partner shows its batches and coupon counts.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-01-BE | [123nktk11e0](https://app.clickup.com/t/123nktk11e0) | Partners API |
| E6-01-FE | [123nktk11e1](https://app.clickup.com/t/123nktk11e1) | Partner screens |
| E6-01-TEST | [123nktk11e2](https://app.clickup.com/t/123nktk11e2) | Add, edit, hide; counts match the batches |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-01-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D11, D14, D18 in [PLAN.md](PLAN.md).

- `admin/partners`: list and detail need `coupons.view`; create, edit, hide and show need `coupons.manage`. Name required, unique (ignoring case), up to 100 characters, not translated. Contact name, phone, email and note are optional.
- Hide and show: a hidden partner gets no new batches (422); its existing coupons keep working.
- The partner list and detail show the batch count and the coupon counts by status (unused, reserved, used, expired, disabled).
- Audit: `partner.created`, `partner.updated`, `partner.hidden`, `partner.shown`.
- `coupons.view` and `coupons.manage` are held by Super Admin and the payments officer role only; `permissions:sync` adds them to that role. Any other Admin gets 403.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-01-01 | 1, 4 | Feature | `test_TC_E6_01_01_admin_creates_a_partner_and_it_is_audited` |
| TC-E6-01-02 | 1 | Feature | `test_TC_E6_01_02_partner_name_is_required_and_unique_ignoring_case` |
| TC-E6-01-03 | 1, 4 | Feature | `test_TC_E6_01_03_admin_edits_a_partner_and_it_is_audited` |
| TC-E6-01-04 | 2, 4 | Feature | `test_TC_E6_01_04_hidden_partner_gets_no_new_batch_and_its_coupons_still_work` |
| TC-E6-01-05 | 3 | Feature | `test_TC_E6_01_05_partner_counts_match_its_batches_and_coupons` |
| TC-E6-01-06 | 5 | Feature | `test_TC_E6_01_06_admin_without_coupon_permissions_gets_403` |
| TC-E6-01-07 | 5 | Feature | `test_TC_E6_01_07_permissions_sync_gives_payments_officer_coupon_permissions` |
