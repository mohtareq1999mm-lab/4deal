# E1-03 Sign in, sign out and recover a password

ClickUp: https://app.clickup.com/t/123nktk1179 (updated 2026-12-03). Stages: S8 (Admin), S10 (User). Tickets: #9, #10, #14, #15.

User story: As a user, I want to sign in, sign out and recover my password, so that I can use my account safely.

## Acceptance criteria (word for word)

1. A user signs in with a mobile number (same rules as E1-01) or an email, plus a password. Signing out ends the session on the server, not only in the browser.
2. Wrong passwords: after 5 wrong attempts on an account the user waits 15 minutes (Admin: after 3). There is a separate limit per IP address. The message is always the same ("credentials are incorrect"). A suspended account sees "your account is suspended, contact support" only after the correct password is entered.
3. Session length: a user stays signed in 30 days, renewed each time the account is used. An Admin stays signed in 1 day from sign-in, not renewed. This applies to every sign-in method.
4. Suspending an account makes any request with its existing tokens fail within 1 minute, and all its refresh tokens are revoked.
5. Sessions use JWT: a short-lived token plus a revocable refresh token in a secure cookie. The mechanism is a technical decision for the backend team (see the BE discussion points).
6. Each use of a refresh token issues a new one. The previous token still works for 20 seconds after it is replaced, so two open tabs do not sign the user out. Using it after that revokes every session of that account.
7. Password recovery sends a one-time code to the account's email, with the same rules as registration (6 digits, 10 minutes, 3 wrong attempts burns the code, 60-second wait, 3 sends per hour). The code works only for recovery. The answer is the same whether or not the account exists. Choosing the new password is allowed only after a valid code, enforced on the server. A CAPTCHA protects this form.
8. Changing or resetting a password revokes all other sessions and sends an email notice.
9. Admin sign-in: password, invisible CAPTCHA and a 6-digit email code (same rules), once per sign-in. Each Admin gets 8 one-time backup codes for emergencies when the email does not arrive. Every use of a backup code is audited. The code step is never skipped automatically when email sending fails.

## Endpoints

| Method and path | Request | Response |
|---|---|---|
| `POST /api/v1/auth/login` | `login` (mobile or email), `password` | 200 tokens; cookie |
| `POST /api/v1/auth/refresh` | cookie | 200 new access token, new cookie |
| `POST /api/v1/auth/logout` | `all_devices?` | 204 |
| `POST /api/v1/auth/forgot-password` | `email`, `captcha_token` | 204 (same answer always) |
| `POST /api/v1/auth/reset-password` | `email`, `code`, `password` | 204 |
| `POST /api/v1/admin/auth/login` | `email`, `password`, `captcha_token` | 200 `{challenge_id}` (never a token) |
| `POST /api/v1/admin/auth/verify` | `challenge_id`, `code` or `backup_code` | 200 tokens; cookie |
| `POST /api/v1/admin/auth/refresh`, `.../logout` | as above, path-limited cookie | |
| `POST /api/v1/admin/auth/backup-codes/regenerate` | none | 200 new codes, shown once |

## Tables and columns

- `verification_codes`: `id`, `subject_type`, `subject_id` or `email`, `purpose` (registration, password_recovery, admin_sign_in, email_change, admin_invitation), `code_hmac`, `attempts`, `expires_at`, `consumed_at`, `cancelled_at`.
- `refresh_tokens`: `id`, `family_id`, `subject_type`, `subject_id`, `token_hash`, `replaced_at`, `expires_at`, `revoked_at`, `ip`, `device`.
- `admin_backup_codes`: `admin_id`, `code_hash`, `used_at`.

## Error codes

`auth.invalid_credentials`, `auth.account_suspended`, `auth.too_many_attempts` (with `meta.retry_after`), `auth.code_invalid`, `auth.code_expired`, `auth.code_burned`, `auth.challenge_invalid`, `auth.token_expired`, `auth.refresh_reused`, `auth.captcha_failed`, `auth.unauthenticated`, `auth.wrong_guard`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-03-01 | 1 | Feature | `test_TC_E1_03_01_sign_in_by_mobile_and_by_email` |
| TC-E1-03-02 | 1 | Feature | `test_TC_E1_03_02_sign_out_revokes_refresh_token_on_server` |
| TC-E1-03-03 | 2 | Feature | `test_TC_E1_03_03_five_wrong_passwords_lock_user_for_15_minutes` |
| TC-E1-03-04 | 2 | Feature | `test_TC_E1_03_04_three_wrong_passwords_lock_admin` |
| TC-E1-03-05 | 2 | Feature | `test_TC_E1_03_05_separate_ip_limit` |
| TC-E1-03-06 | 2 | Feature | `test_TC_E1_03_06_suspended_message_only_after_correct_password` |
| TC-E1-03-07 | 3 | Integration | `test_TC_E1_03_07_user_session_30_days_renewed_admin_1_day_not` |
| TC-E1-03-08 | 4 | Feature | `test_TC_E1_03_08_suspended_user_refused_within_1_minute` |
| TC-E1-03-09 | 5 | Feature | `test_TC_E1_03_09_access_token_valid_15_minutes_refresh_in_cookie` |
| TC-E1-03-10 | 6 | Feature | `test_TC_E1_03_10_previous_refresh_token_works_within_20_seconds` |
| TC-E1-03-11 | 6 | Feature | `test_TC_E1_03_11_reuse_after_grace_revokes_family` |
| TC-E1-03-12 | 7 | Feature | `test_TC_E1_03_12_recovery_wrong_expired_reused_codes` |
| TC-E1-03-13 | 7 | Feature | `test_TC_E1_03_13_recovery_same_answer_for_unknown_email` |
| TC-E1-03-14 | 7 | Feature | `test_TC_E1_03_14_recovery_needs_valid_code_and_captcha` |
| TC-E1-03-15 | 8 | Feature | `test_TC_E1_03_15_password_change_revokes_other_sessions_and_notifies` |
| TC-E1-03-16 | 9 | Feature | `test_TC_E1_03_16_admin_two_step_sign_in` |
| TC-E1-03-17 | 9 | Feature | `test_TC_E1_03_17_backup_code_used_once_and_audited` |
| TC-E1-03-18 | 9 | Feature | `test_TC_E1_03_18_code_step_not_skipped_when_email_fails` |

Extra cases (D33):

| Id | Case | Suite | Test name |
|---|---|---|---|
| TC-E1-03-19 | Sign out everywhere, then sign in in the same second: new token works | Feature | `test_TC_E1_03_19_signout_all_then_signin_same_second` |
| TC-E1-03-20 | A user token on an admin route is refused, and the reverse | Feature | `test_TC_E1_03_20_tokens_refused_on_other_guard` |
| TC-E1-03-21 | Step 2 with a wrong or expired `challenge_id` is refused | Feature | `test_TC_E1_03_21_bad_challenge_refused` |
| TC-E1-03-22 | Google-only account on password sign-in sees the E1-02 message | Feature | `test_TC_E1_03_22_google_only_message` |
