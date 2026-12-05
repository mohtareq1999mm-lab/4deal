# E1-11 Suspend and reactivate an account

ClickUp: https://app.clickup.com/t/123nktk12qk (updated 2026-12-03). Stage: S15. Tickets: #20, #21.

User story: As an Admin, I want to suspend and reactivate user accounts, so that I can stop abuse quickly.

## Acceptance criteria (word for word)

1. The permissions are users.suspend and users.activate.
2. A reason is required when suspending.
3. A suspended user is signed out within 1 minute (E1-03), cannot sign in, and sees "your account is suspended, contact support" after entering the correct password.
4. Reactivation restores sign-in.
5. Both actions are audited with the reason.
6. A simple users list for Admins (permission users.view): search by email or mobile number, filter by status (pending, active, suspended), and an account details view. Suspend, reactivate and release mobile number (E1-01) are available from it.
7. What happens to the user's ads and subscriptions is decided in the ads and packages epics.

## Endpoints (guard `admin`)

| Method and path | Permission |
|---|---|
| `GET /api/v1/admin/users` (`search`, `status`, `page`, `per_page`) | `users.view` |
| `GET /api/v1/admin/users/{user}` | `users.view` |
| `POST /api/v1/admin/users/{user}/suspend` (`reason` required) | `users.suspend` |
| `POST /api/v1/admin/users/{user}/reactivate` | `users.activate` |
| `POST /api/v1/admin/users/{user}/release-mobile` | `users.release_mobile` |

Suspend revokes the user's refresh tokens, sets `tokens_valid_after`, and clears the status cache.

## Error codes

`validation.failed` (reason missing), `authz.forbidden`, `auth.account_suspended`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-11-01 | 1 | Feature | `test_TC_E1_11_01_actions_need_their_own_permissions` |
| TC-E1-11-02 | 2 | Feature | `test_TC_E1_11_02_suspend_requires_reason` |
| TC-E1-11-03 | 3 | Feature | `test_TC_E1_11_03_suspended_user_refused_within_1_minute` |
| TC-E1-11-04 | 3 | Feature | `test_TC_E1_11_04_suspension_message_only_after_correct_password` |
| TC-E1-11-05 | 4 | Feature | `test_TC_E1_11_05_reactivated_user_can_sign_in` |
| TC-E1-11-06 | 5 | Feature | `test_TC_E1_11_06_suspend_and_reactivate_are_audited_with_reason` |
| TC-E1-11-07 | 6 | Feature | `test_TC_E1_11_07_users_list_search_filter_and_details` |
| TC-E1-11-08 | 7 | manual | Ads and subscriptions rule (ads and packages epics) |
