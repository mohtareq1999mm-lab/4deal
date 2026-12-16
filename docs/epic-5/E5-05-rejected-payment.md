# E5-05 Rejected payment

ClickUp: [E5-05 Rejected payment](https://app.clickup.com/t/123nktk118c) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #74 (cancel), #76 (reject).

User story: As an advertiser, I want to know why my payment was rejected, so that I can send it again.

## Acceptance criteria (word for word)

1. The request becomes rejected with its reason and the coupon use is released.
2. The user can submit a new request.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-05-BE | [123nktk11dr](https://app.clickup.com/t/123nktk11dr) | Rejection with reason (coupon release moves to Epic 6); owner cancel |
| E5-05-FE | [123nktk11dt](https://app.clickup.com/t/123nktk11dt) | Show the reason and a new request action; cancel button |
| E5-05-TEST | [123nktk11du](https://app.clickup.com/t/123nktk11du) | A new request works after rejection or cancel |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-05-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D1, D5, D14, D15, D16, D22 in [PLAN.md](PLAN.md).

- `POST admin/payment-requests/{id}/reject` (`payments.reject`): reason required, up to 500 characters. The request becomes `rejected` (final) under a row lock; not `pending`: 409 `payments.request_not_pending`. Audit `payment.rejected` with the reason. The user gets "payment rejected" (package and reason) in the app and by email, in their language, after commit. No coupon release (Epic 6).
- The user may submit a new request for the same package at once.
- `POST /me/payment-requests/{id}/cancel`: the owner cancels a pending request; it becomes `cancelled` (final) under a row lock and frees the one-pending-per-package rule. Audit `payment.cancelled`. Approved, rejected or cancelled: 409 `payments.request_not_pending`. Another user's request: 404.
- Rejected and cancelled requests keep their row and proof file. The Admin cannot reopen a rejected request.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-05-01 | 1 | Feature | `test_TC_E5_05_01_reject_needs_a_reason_up_to_500_characters` |
| TC-E5-05-02 | 1 | Feature | `test_TC_E5_05_02_rejection_is_audited_and_notifies_in_app_and_email` |
| TC-E5-05-03 | 1 | Feature | `test_TC_E5_05_03_rejecting_a_non_pending_request_gets_409` |
| TC-E5-05-04 | 2 | Feature | `test_TC_E5_05_04_new_request_for_the_same_package_after_rejection_works` |
| TC-E5-05-05 | 3 | Feature | `test_TC_E5_05_05_owner_cancels_a_pending_request_and_it_is_audited` |
| TC-E5-05-06 | 3 | Feature | `test_TC_E5_05_06_new_request_for_the_same_package_after_cancel_works` |
| TC-E5-05-07 | 3 | Feature | `test_TC_E5_05_07_cancelling_a_final_request_gets_409` |
| TC-E5-05-08 | 3 | Feature | `test_TC_E5_05_08_cancelling_another_users_request_gets_404` |
| TC-E5-05-09 | 4 | Integration | `test_TC_E5_05_09_rejected_and_cancelled_requests_keep_row_and_proof` |
