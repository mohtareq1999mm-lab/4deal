# E5-04 What approval does

ClickUp: [E5-04 What approval does](https://app.clickup.com/t/123nktk118b) (pulled 2026-12-15). Priority: P0. Teams: BE. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #72 (`grant` terms), #77 (approval), #78 (PDF and notification).

User story: As an Admin, I want one approval to do everything needed, so that nothing is left half done.

## Acceptance criteria (word for word)

1. Approving a request does all of these or none: creates the subscription (approved, not started), confirms the coupon use, issues the invoice, notifies the user, and writes the audit entry.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-04-BE | [123nktk11dp](https://app.clickup.com/t/123nktk11dp) | Approval in one transaction: subscription, coupon (Epic 6), invoice, notification, audit |
| E5-04-TEST | [123nktk11dq](https://app.clickup.com/t/123nktk11dq) | A failure in the middle leaves no subscription and no invoice |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-04-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D5, D7, D10, D11, D15, D16, D28, D30 in [PLAN.md](PLAN.md).

- One transaction: lock the request (not `pending`: 409 `payments.request_not_pending`), lock the user, `grant(user, package, purchase, terms: snapshot)` (subscription `approved`, not started), write the invoice row with the year counter locked (E5-06), audit `payment.approved` with the invoice number and subscription id. All or none. No coupon (Epic 6).
- After commit, one queued job renders the PDF once (skipped when the file exists), then sends "payment confirmed" (package, amount, invoice number, PDF attached to the email; in the app and by email, in the user's language) through `ReminderService::sendOnce`. 5 tries, backoff 1, 5, 15 and 60 minutes; a final failure reaches the failed-job alert. A PDF failure never rolls back the approval.
- Epic 4 change (the only approved one, D30), done in Epic 5's first ticket after #63 is merged: `grant` gets `?array $terms = null` as its last parameter and copies `$terms ?? the package's current values`; the copied fields live in `Subscription::COPIED_FIELDS`. The gift is unchanged. Any other Epic 4 mismatch: stop and ask the user (D28).

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-04-01 | 1 | Feature | `test_TC_E5_04_01_approval_creates_approved_purchase_invoice_and_audit` |
| TC-E5-04-02 | 1 | Integration | `test_TC_E5_04_02_failure_in_the_middle_leaves_no_subscription_and_no_invoice` |
| TC-E5-04-03 | 1 | Integration | `test_TC_E5_04_03_subscription_gets_the_frozen_terms_not_the_edited_package` |
| TC-E5-04-04 | 1 | Feature | `test_TC_E5_04_04_approving_a_non_pending_request_gets_409` |
| TC-E5-04-05 | 1 | Integration | `test_TC_E5_04_05_approve_and_cancel_at_once_only_one_wins` |
| TC-E5-04-06 | 2 | Integration | `test_TC_E5_04_06_pdf_job_retries_without_a_second_notification` |
| TC-E5-04-07 | 2 | Integration | `test_TC_E5_04_07_pdf_failure_keeps_the_approval` |
| TC-E5-04-08 | 2 | Feature | `test_TC_E5_04_08_payment_confirmed_in_app_and_email_with_pdf_in_user_locale` |
| TC-E5-04-09 | 3 | Integration | `test_TC_E4_04_grant_uses_given_terms` (Epic 4 test) |
| TC-E5-04-10 | 3 | Unit | `test_TC_E5_04_10_snapshot_keys_equal_the_copied_columns` |
