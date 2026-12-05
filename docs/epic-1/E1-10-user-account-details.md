# E1-10 User account details

ClickUp: https://app.clickup.com/t/123nktk12qj. Stage: S14. Ticket: #19.

User story: As a user, I want to manage my account details, so that I can keep them correct and safe.

## Acceptance criteria (word for word)

1. Change password: needs the current password, revokes all other sessions and sends an email notice. A Google-only account creates its first password through Forgot password.
2. Change email: a code is sent to the new email (same code rules as E1-01), the change applies only after the code is entered, and a notice is sent to the old email.
3. Change mobile number: same format and uniqueness rules as E1-01. The number is not verified.
4. Change language preference (also updated when the user switches language on the site).
5. Account deletion is not in Release 1 and is decided later with legal (personal data law).

## Endpoints

| Method and path | Request | Response |
|---|---|---|
| `PUT /api/v1/me/password` | `current_password`, `password` | 204 |
| `POST /api/v1/me/email/request` | `email` | 204; code to the new email (purpose `email_change`) |
| `POST /api/v1/me/email/confirm` | `code` | 200 |
| `PUT /api/v1/me/mobile` | `mobile` | 200 (ends "number missing") |
| `PATCH /api/v1/me/language` | `locale` | 200 |

## Error codes

`auth.current_password_wrong`, `identity.email_taken`, `identity.mobile_taken`, `identity.arabic_digits_not_allowed`, `auth.code_invalid`, `auth.code_expired`, `auth.code_burned`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-10-01 | 1 | Feature | `test_TC_E1_10_01_password_change_needs_current_and_revokes_other_sessions` |
| TC-E1-10-02 | 1 | Feature | `test_TC_E1_10_02_password_change_sends_notice` |
| TC-E1-10-03 | 2 | Feature | `test_TC_E1_10_03_email_change_applies_only_after_valid_code` |
| TC-E1-10-04 | 2 | Feature | `test_TC_E1_10_04_wrong_and_expired_email_change_codes` |
| TC-E1-10-05 | 2 | Feature | `test_TC_E1_10_05_new_email_already_taken_is_refused` |
| TC-E1-10-06 | 2 | Feature | `test_TC_E1_10_06_old_email_gets_notice` |
| TC-E1-10-07 | 3 | Feature | `test_TC_E1_10_07_mobile_change_follows_e1_01_rules` |
| TC-E1-10-08 | 3 | Feature | `test_TC_E1_10_08_adding_number_after_release_ends_number_missing` |
| TC-E1-10-09 | 4 | Feature | `test_TC_E1_10_09_language_preference_is_saved` |
| TC-E1-10-10 | 5 | manual | No account deletion exists (review) |
