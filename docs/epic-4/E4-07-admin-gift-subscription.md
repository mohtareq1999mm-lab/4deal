# E4-07 Admin gift subscription

ClickUp: [E4-07 Admin gift subscription](https://app.clickup.com/t/123nktk1186) (pulled 2026-12-15). Priority: P1. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want to give a user a package for a period I choose, so that I can reward or help them.

## Acceptance criteria (word for word)

1. The Admin picks a user, a package, a start and an end.
2. It is a normal subscription with the source "Admin gift": no payment request and no invoice.
3. The same rules apply: allowance, rights, and stopping at the end.
4. The gift is audited, and the user gets an in-app notification and an email naming the package.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-07-BE | [123nktk11d5](https://app.clickup.com/t/123nktk11d5) | Gift subscription with source Admin gift, Admin-set start and end |
| E4-07-FE | [123nktk11d6](https://app.clickup.com/t/123nktk11d6) | Gift screen |
| E4-07-TEST | [123nktk11d7](https://app.clickup.com/t/123nktk11d7) | No payment request or invoice; no ads before the start; ads stop at the end; audit entry written |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-07-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D8, D20, D26, D27 in [PLAN.md](PLAN.md).

- The gift runs exactly from the Admin's start date to the Admin's end date; the first-ad and day-8 rules do not apply. Approved before its start, active from it; no ads before its start.
- A confirmation step shows the user, the package and the dates before the gift is granted.
- Notification in the app and by email through Epic 11 (no longer email only).
- Permission `subscriptions.gift`. Audit entry for the gift. No Admin cancel.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-07-01 | 1 | Feature | `test_TC_E4_07_01_gift_runs_exactly_from_admin_start_to_admin_end` |
| TC-E4-07-02 | 1 | Integration | `test_TC_E4_07_02_gift_is_approved_before_start_and_active_from_it` |
| TC-E4-07-03 | 2 | Feature | `test_TC_E4_07_03_gift_preview_shows_user_package_and_dates_before_confirm` |
| TC-E4-07-04 | 3 | Feature | `test_TC_E4_07_04_gift_received_notification_in_app_and_email` |
| TC-E4-07-05 | 4 | Feature | `test_TC_E4_07_05_admin_without_subscriptions_gift_gets_403` |
| TC-E4-07-06 | 4 | Feature | `test_TC_E4_07_06_gift_is_audited_and_creates_no_payment_request` |
