# E6-04 Reserve, confirm and release

ClickUp: [E6-04 Reserve, confirm and release](https://app.clickup.com/t/123nktk118h) (pulled 2026-12-17). Priority: P1. Teams: BE. Sprint: sprint-7. Decision status: Confirmed.

GitHub: not created yet.

User story: As the platform, we want coupon use to be safe when many people try the same code, so that a code never goes past its allowed uses.

## Acceptance criteria (word for word)

1. A use is reserved when the purchase request is submitted, confirmed when the Admin approves the payment, and released when the request is rejected.
2. When two people use the last allowed use at the same moment, only one succeeds.
3. Reserved uses count against the code's limit.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-04-BE | [123nktk11eb](https://app.clickup.com/t/123nktk11eb) | Reservation with a lock on the code |
| E6-04-TEST | [123nktk11ec](https://app.clickup.com/t/123nktk11ec) | Two simultaneous attempts on the last use (second BE); reject releases the use |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-04-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D2, D9, D20 in [PLAN.md](PLAN.md).

- Submit with a coupon: inside the request transaction the coupon row is locked, the limits are checked (reserved plus confirmed uses below the coupon's uses; this User has no reserved or confirmed use) and a reserved use is written.
- Approval confirms the use inside the approval transaction.
- Rejection and owner cancel release the use inside their transactions.
- A reserved use is honoured at approval even if the batch has ended or was disabled since.
- Two Users taking the last use at the same moment: one succeeds, the other gets 422 `coupons.used_up`.
- Payments calls the Coupons module only through check, reserve, confirm and release; Coupons never reads or writes payment requests.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-04-01 | 1 | Integration | `test_TC_E6_04_01_submit_reserves_a_use_under_a_row_lock` |
| TC-E6-04-02 | 1 | Integration | `test_TC_E6_04_02_reserved_uses_count_against_the_limit` |
| TC-E6-04-03 | 2 | Feature | `test_TC_E6_04_03_approval_confirms_the_use` |
| TC-E6-04-04 | 3 | Feature | `test_TC_E6_04_04_rejection_releases_the_use` |
| TC-E6-04-05 | 3 | Feature | `test_TC_E6_04_05_owner_cancel_releases_the_use` |
| TC-E6-04-06 | 4 | Feature | `test_TC_E6_04_06_reserved_use_is_honoured_after_the_batch_ends_or_is_disabled` |
| TC-E6-04-07 | 5 | System | `test_TC_E6_04_07_two_simultaneous_attempts_on_the_last_use_only_one_succeeds` |
| TC-E6-04-08 | 1, 2, 3 | Integration | `test_TC_E6_04_08_failed_approval_or_rejection_leaves_the_use_unchanged` |
