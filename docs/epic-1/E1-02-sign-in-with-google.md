# E1-02 Sign in with Google

ClickUp: https://app.clickup.com/t/123nktk1178. Stage: S13. Ticket: #18.

User story: As a visitor, I want to use my Google account, so that I can join without a new password.

## Acceptance criteria (word for word)

1. A user can sign up or sign in with Google.
2. A notice under the Google button says that continuing means agreeing to the Terms and the Privacy Policy, with links. The acceptance is stored the same way as in E1-01.
3. The Google account is identified by the Google user id, not by the email.
4. If Google's email is verified and matches an existing account, the sign-in links to that account automatically. If the existing account is still pending, Google activates it and the password saved with it is discarded.
5. A user who signed up with Google is asked for the mobile number before posting an ad. The backend refuses to create an ad until the number exists, not only the frontend.
6. A Google-only account (no password) that tries to sign in with mobile and password sees a clear message ("your account uses Google, sign in with Google or use Forgot password to create a password"). Forgot password works for such accounts.
7. Inside the Facebook and Instagram in-app browsers the Google button is hidden and replaced by a hint to open the page in Chrome or Safari, with the email registration option next to it.
8. Admin accounts cannot sign in with Google.
9. Google sign-in has an on/off switch in the dashboard (see E1-06).
10. Facebook sign-in is not in Release 1.

## Endpoints

| Method and path | Request | Response |
|---|---|---|
| `POST /api/v1/auth/google` | `id_token`, `accepted_terms` (for new users) | 200, access token, refresh cookie |

The backend checks the ID token signature against Google's public keys (cached), and `aud`, `iss`, `exp` and `email_verified`.

## Tables and columns

- `users`: add `google_sub` (unique, nullable); `password` nullable.
- `legal_acceptances`: as in E1-01.

## Error codes

`auth.google_disabled`, `auth.google_token_invalid`, `auth.google_email_unverified`, `auth.google_only_account` (the E1-02 message on password sign-in), `auth.account_suspended`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-02-01 | 1 | Acceptance | `test_TC_E1_02_01_new_google_user_is_created_and_signed_in` |
| TC-E1-02-02 | 2 | Feature | `test_TC_E1_02_02_google_signup_stores_acceptance` |
| TC-E1-02-03 | 3 | Feature | `test_TC_E1_02_03_user_is_identified_by_google_sub_not_email` |
| TC-E1-02-04 | 4 | Feature | `test_TC_E1_02_04_existing_verified_email_is_linked` |
| TC-E1-02-05 | 4 | Feature | `test_TC_E1_02_05_pending_account_is_activated_and_password_discarded` |
| TC-E1-02-06 | 5 | Unit | `test_TC_E1_02_06_google_user_starts_number_missing` (ad refusal belongs to the ads epic) |
| TC-E1-02-07 | 6 | Feature | `test_TC_E1_02_07_google_only_account_sees_specific_message` |
| TC-E1-02-08 | 6 | Feature | `test_TC_E1_02_08_forgot_password_works_for_google_only_account` |
| TC-E1-02-09 | 7 | manual | In-app browser detection and hint (FE) |
| TC-E1-02-10 | 8 | Feature | `test_TC_E1_02_10_admin_cannot_sign_in_with_google` |
| TC-E1-02-11 | 9 | Feature | `test_TC_E1_02_11_google_refused_when_switch_off` |
| TC-E1-02-12 | 10 | manual | No Facebook sign-in exists (review) |

Extra cases: bad audience, expired token and a suspended user are Feature tests `TC-E1-02-13` (`..._bad_audience_or_expired_token_refused`) and `TC-E1-02-14` (`..._suspended_user_refused`). Use `Http::fake` for the keys.
