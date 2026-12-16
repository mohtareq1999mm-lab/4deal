# E5-03 Admin review of requests

ClickUp: [E5-03 Admin review of requests](https://app.clickup.com/t/123nktk118a) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #75 (Admin notifications), #76 (review).

User story: As an Admin, I want to review payment requests, so that I only activate paid ones.

## Acceptance criteria (word for word)

1. Pending requests are listed with a filter and show package, amount, method, coupon and proof file.
2. The Admin approves or rejects; a rejection needs a reason that the user sees.
3. Proof files are visible only to people with the payments permission.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-03-BE | [123nktk11dj](https://app.clickup.com/t/123nktk11dj) | Pending list with filters, approve, reject with reason |
| E5-03-FE | [123nktk11dk](https://app.clickup.com/t/123nktk11dk) | Review screen with proof viewer |
| E5-03-UI | [123nktk11dm](https://app.clickup.com/t/123nktk11dm) | Review screen design |
| E5-03-TEST | [123nktk11dn](https://app.clickup.com/t/123nktk11dn) | Proof visible only with the payments permission (security) |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-03-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D12, D13, D14, D19, D20, D25 in [PLAN.md](PLAN.md).

- `GET admin/payment-requests` (`payments.view`): filters `status` (default `pending`), `package_id`, `method_id`, `user_id`, `from` and `to` (Cairo submitted date); oldest first for pending, newest first otherwise; paged; `meta.pending_count`. Shows package, amount, method and proof. No coupon (Epic 6).
- `GET admin/payment-requests/{id}`: the frozen snapshot and a "package changed since request" flag.
- `GET admin/payment-requests/{id}/proof`: streamed after the `payments.view` check; no public or temporary URL; viewing is not audited.
- `POST .../{id}/approve` (`payments.approve`, E5-04) and `POST .../{id}/reject` (`payments.reject`, reason required, up to 500 characters, E5-05).
- Permissions `payments.view`, `payments.approve`, `payments.reject`; the seeded "Payments officer" role gets all three; Super Admin through `permissions:sync`.
- Admin in-app notifications: `Admin` becomes notifiable; `GET admin/notifications`, `GET admin/notifications/unread-count`, `POST admin/notifications/{id}/read`, `POST admin/notifications/read-all` on the Admin guard, reusing the Epic 11 service and resource. Another Admin's notification: 404.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-03-01 | 1 | Feature | `test_TC_E5_03_01_pending_list_is_oldest_first_with_pending_count` |
| TC-E5-03-02 | 1 | Feature | `test_TC_E5_03_02_list_filters_by_status_package_method_user_and_dates` |
| TC-E5-03-03 | 2 | Feature | `test_TC_E5_03_03_detail_flags_a_package_changed_since_request` |
| TC-E5-03-04 | 3 | Feature | `test_TC_E5_03_04_admin_with_payments_view_streams_the_proof` |
| TC-E5-03-05 | 3 | Feature | `test_TC_E5_03_05_admin_without_payments_view_gets_403_on_proof` |
| TC-E5-03-06 | 3 | Feature | `test_TC_E5_03_06_proof_has_no_public_url` |
| TC-E5-03-07 | 4 | Feature | `test_TC_E5_03_07_approve_and_reject_need_their_own_permission` |
| TC-E5-03-08 | 5 | Integration | `test_TC_E5_03_08_payments_officer_role_holds_the_three_permissions` |
| TC-E5-03-09 | 6 | Feature | `test_TC_E5_03_09_admin_lists_counts_and_reads_own_notifications` |
| TC-E5-03-10 | 6 | Feature | `test_TC_E5_03_10_another_admins_notification_gets_404` |
