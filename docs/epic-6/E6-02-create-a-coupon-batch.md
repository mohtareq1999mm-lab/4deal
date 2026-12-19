# E6-02 Create a coupon batch

ClickUp: [E6-02 Create a coupon batch](https://app.clickup.com/t/123nktk118f) (pulled 2026-12-17). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-7. Decision status: Confirmed.

GitHub: not created yet.

User story: As an Admin, I want to create many coupons at once for a partner, so that I can hand them out as part of a deal.

## Acceptance criteria (word for word)

1. A batch has a partner, a name, a quantity (for example 1000), a prefix of 3 capital letters, the number of random digits (default 6, at least 6), a discount (percent or fixed amount), start and end dates, how many times each code can be used, and the packages it applies to.
2. Creating a batch generates all its codes.
3. A code is the prefix plus random digits and is unique across the platform; a collision generates a new code.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-02-BE | [123nktk11e3](https://app.clickup.com/t/123nktk11e3) | Batch creation and unique code generation |
| E6-02-FE | [123nktk11e4](https://app.clickup.com/t/123nktk11e4) | Batch form |
| E6-02-UI | [123nktk11e5](https://app.clickup.com/t/123nktk11e5) | Batch form design |
| E6-02-TEST | [123nktk11e6](https://app.clickup.com/t/123nktk11e6) | 1000 codes are unique, the prefix and digit count are right, the limits are saved |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-02-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D2, D3, D4, D7, D10, D16, D17, D18 in [PLAN.md](PLAN.md).

- `POST admin/coupon-batches` (`coupons.manage`): partner (not hidden), name, quantity 1 to 10,000, prefix of exactly 3 capital letters, random digits 6 to 12 (default 6), discount type `percent` (1 to 100) or `fixed` (at least 1 EGP), start and end Cairo dates (start on or before end, end not in the past), uses per coupon (at least 1, default 1), and at least one existing package. Invalid: 422.
- Creating the batch makes all its coupons in one transaction: prefix plus random digits, unique across the platform; a collision makes a new code. All or none.
- After creation only the name and the end date can change (same date rules); any other field gets 422.
- The Admin disables a batch or a single coupon: no new uses; reserved and used uses stay. No delete.
- `GET admin/coupon-batches/{id}/codes.csv` (`coupons.manage`): one row per coupon with code and status, streamed. Every download is audited `coupon_batch.exported` (Admin, batch, time).
- Audit: `coupon_batch.created`, `coupon_batch.updated`, `coupon_batch.disabled`, `coupon.disabled`.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-02-01 | 1 | Feature | `test_TC_E6_02_01_batch_fields_are_validated` |
| TC-E6-02-02 | 1 | Feature | `test_TC_E6_02_02_batch_for_a_hidden_partner_gets_422` |
| TC-E6-02-03 | 2, 6 | Feature | `test_TC_E6_02_03_creating_a_batch_of_1000_makes_1000_unique_codes_and_is_audited` |
| TC-E6-02-04 | 2 | Unit | `test_TC_E6_02_04_code_is_the_prefix_plus_the_set_number_of_digits` |
| TC-E6-02-05 | 2 | Integration | `test_TC_E6_02_05_collision_makes_a_new_code` |
| TC-E6-02-06 | 1 | Integration | `test_TC_E6_02_06_limits_dates_discount_and_packages_are_saved` |
| TC-E6-02-07 | 3, 6 | Feature | `test_TC_E6_02_07_only_name_and_end_date_can_change` |
| TC-E6-02-08 | 4, 6 | Feature | `test_TC_E6_02_08_disabled_batch_or_coupon_takes_no_new_use_and_keeps_reserved_ones` |
| TC-E6-02-09 | 5 | Feature | `test_TC_E6_02_09_codes_csv_lists_every_coupon_and_is_audited` |
| TC-E6-02-10 | 5 | Feature | `test_TC_E6_02_10_codes_csv_needs_coupons_manage` |
