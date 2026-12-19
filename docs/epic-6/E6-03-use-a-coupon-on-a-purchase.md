# E6-03 Use a coupon on a purchase

ClickUp: [E6-03 Use a coupon on a purchase](https://app.clickup.com/t/123nktk118g) (pulled 2026-12-17). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-7. Decision status: Confirmed.

GitHub: not created yet.

User story: As an advertiser, I want to enter a coupon when I buy a package, so that I pay less.

## Acceptance criteria (word for word)

1. The user enters a code in the purchase request. The system checks that it exists, is inside its dates, applies to the chosen package, has uses left, and that this user has not used this code before.
2. The price shown includes the discount; the request stores the original price, the discount and the amount to pay.
3. A coupon is a percentage or a fixed amount, with start and end dates, a total use limit and a limit per user. A purchase takes one coupon; coupons do not combine.
4. Wrong code attempts are limited per user.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-03-BE | [123nktk11e7](https://app.clickup.com/t/123nktk11e7) | Code checks, price with discount, attempt limit |
| E6-03-FE | [123nktk11e8](https://app.clickup.com/t/123nktk11e8) | Coupon field in the purchase flow |
| E6-03-UI | [123nktk11e9](https://app.clickup.com/t/123nktk11e9) | Coupon field and messages |
| E6-03-TEST | [123nktk11ea](https://app.clickup.com/t/123nktk11ea) | Expired, wrong package, used code, too many wrong attempts |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-03-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D2, D3, D5, D6, D7, D8, D14, D15 in [PLAN.md](PLAN.md).

- `POST /me/payment-requests` takes an optional `coupon_code`; spaces are removed and letters upper-cased before the check. One coupon per request.
- Checks, in order, each a 422: unknown, disabled or not started: `coupons.invalid`; past its end date: `coupons.expired`; package not in the batch: `coupons.wrong_package`; no uses left or this User already holds a reserved or confirmed use: `coupons.used_up`.
- Discount: a percentage is rounded to the nearest whole EGP (half up); a fixed amount is capped at the price. The request stores `price`, `discount` and `total` (never below 0) and freezes the coupon code and the discount type and value.
- Wrong codes: 5 per User in 15 minutes, then 429 until the window ends. A right code does not count. The submit and the check preview share one counter.
- `POST /me/coupons/check` with `package_id` and `coupon_code`: returns `price`, `discount` and `total`; reserves nothing; same checks and errors.
- A User whose use was released (rejected or cancelled) may use the same coupon again.
- The owner's and the Admin's request views show the coupon code and the discount; the invoice shows the coupon code and a discount line, without the partner name.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-03-01 | 1 | Feature | `test_TC_E6_03_01_coupon_code_ignores_case_and_spaces` |
| TC-E6-03-02 | 2 | Feature | `test_TC_E6_03_02_unknown_disabled_or_not_started_code_gets_coupons_invalid` |
| TC-E6-03-03 | 2 | Feature | `test_TC_E6_03_03_expired_code_gets_coupons_expired` |
| TC-E6-03-04 | 2 | Feature | `test_TC_E6_03_04_wrong_package_gets_coupons_wrong_package` |
| TC-E6-03-05 | 2 | Feature | `test_TC_E6_03_05_used_up_code_or_second_use_by_the_same_user_gets_coupons_used_up` |
| TC-E6-03-06 | 3 | Unit | `test_TC_E6_03_06_percent_rounds_half_up_and_fixed_is_capped_at_the_price` |
| TC-E6-03-07 | 3 | Feature | `test_TC_E6_03_07_request_stores_price_discount_total_and_frozen_coupon` |
| TC-E6-03-08 | 4 | Feature | `test_TC_E6_03_08_sixth_wrong_code_in_15_minutes_gets_429` |
| TC-E6-03-09 | 4 | Feature | `test_TC_E6_03_09_check_and_submit_share_the_wrong_attempt_counter` |
| TC-E6-03-10 | 4 | Feature | `test_TC_E6_03_10_right_code_does_not_count_as_a_wrong_attempt` |
| TC-E6-03-11 | 5 | Feature | `test_TC_E6_03_11_check_returns_price_discount_total_and_reserves_nothing` |
| TC-E6-03-12 | 6 | Feature | `test_TC_E6_03_12_user_may_reuse_a_coupon_after_rejection_or_cancel` |
| TC-E6-03-13 | 7 | Feature | `test_TC_E6_03_13_request_views_and_invoice_show_code_and_discount_without_partner` |
