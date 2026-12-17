# E6-05 Coupon dashboard

ClickUp: [E6-05 Coupon dashboard](https://app.clickup.com/t/123nktk118j) (pulled 2026-12-17). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-7. Decision status: Confirmed.

GitHub: not created yet.

User story: As an Admin, I want to see how each partner's coupons are doing, so that I can report to the partner.

## Acceptance criteria (word for word)

1. Filter by partner, batch and status.
2. Counts of unused, reserved, used and expired codes.
3. Opening a code shows who used it and when.
4. A partner has no login in Release 1.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-05-BE | [123nktk11ed](https://app.clickup.com/t/123nktk11ed) | Filters and counts |
| E6-05-FE | [123nktk11ee](https://app.clickup.com/t/123nktk11ee) | Dashboard screen |
| E6-05-UI | [123nktk11ef](https://app.clickup.com/t/123nktk11ef) | Dashboard design |
| E6-05-TEST | [123nktk11eg](https://app.clickup.com/t/123nktk11eg) | Counts match the codes after use, reservation and rejection |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-05-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D12, D14 in [PLAN.md](PLAN.md).

- `GET admin/coupons` (`coupons.view`): paged; filters `partner_id`, `batch_id` and `status`; `meta` holds the counts by status for the current filter.
- Status of a coupon, first match wins: `used` (at least one confirmed use); `reserved` (at least one reserved use); `disabled` (coupon or batch disabled); `expired` (end date passed; worked out, not stored); `unused`. Each coupon also shows its uses left. A used coupon stays counted as `used` after it is disabled; a coupon both disabled and expired shows `disabled`.
- `GET admin/coupons/{id}` (`coupons.view`): batch, partner, status, uses left, and each use with the User's name, email and mobile, the payment request id, the use state and the reserved, confirmed or released times.
- A partner has no login in Release 1.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-05-01 | 1 | Feature | `test_TC_E6_05_01_list_filters_by_partner_batch_and_status` |
| TC-E6-05-02 | 1, 2 | Feature | `test_TC_E6_05_02_counts_match_the_coupons_after_reserve_confirm_and_release` |
| TC-E6-05-03 | 2 | Unit | `test_TC_E6_05_03_status_follows_the_order_used_reserved_disabled_expired_unused` |
| TC-E6-05-04 | 3 | Feature | `test_TC_E6_05_04_coupon_detail_shows_who_used_it_and_when` |
| TC-E6-05-05 | 1, 3 | Feature | `test_TC_E6_05_05_dashboard_needs_coupons_view` |
