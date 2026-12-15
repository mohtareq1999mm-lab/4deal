# E1-01 Register and verify an account

ClickUp: https://app.clickup.com/t/123nktk1177 (updated 2026-12-03). Stages: S9, S15. Tickets: #13, #21.

User story: As a visitor, I want to create an account, so that I can see contact details and post ads.

## Acceptance criteria (word for word)

1. Registration asks for email, mobile number, password and acceptance of the Terms of Use and the Privacy Policy (one checkbox, unchecked by default). Area is not collected.
2. Email is trimmed and lowercased, plus-addressing is accepted, and the email is unique (database unique index).
3. Mobile number: the field shows a fixed +20 prefix and the user types the rest with English digits (0-9), with a hint. The field accepts the number with or without a leading 0 and cleans a pasted +20 or 0020. After cleaning it must be exactly 10 digits starting with 10, 11, 12 or 15. It is stored in one canonical form (+20XXXXXXXXXX) and is unique (database unique index). The number itself is not verified in Release 1. Arabic-Indic digits are not converted: the field refuses them with a message that explains that English digits (0-9) are required.
4. Password: minimum 8 characters, any characters allowed, no forced complexity, common passwords are blocked, the password cannot equal the mobile number, and the form has a show/hide icon.
5. Abuse protection: an invisible CAPTCHA on the registration form and a limit of 10 code emails per hour per IP address.
6. Verification code: 6 digits (numbers only), sent to the email, valid 10 minutes, single use, used only for registration. After 3 wrong attempts the code is burned and a new one must be requested. A new code cancels the previous one and starts a new attempt counter. Resend waits 60 seconds between requests, with a maximum of 3 sends per hour per email (the first send counts).
7. Code screen: shows the email that was entered with an "Edit email" link (returns to the form with the data kept and updates the same pending account), a resend button with a countdown, a hint to check Spam, and a suggestion when a common domain is mistyped (for example gmial.com).
8. A pending account (code not entered yet) expires after 48 hours and releases its email and mobile number. Registering again with the same email while pending updates the data, including the password, and sends a new code.
9. The account becomes active only after the correct code is entered. The user is then signed in automatically and returned to the page they came from (for example the ad where they pressed Show number). The activation time (activated_at) is the registration date, ~~and it is the start of the free ads monthly cycle~~.
   - Changed 2026-12-14 (Epic 3 decision): there is no account-wide free ads cycle. The free allowance is a fixed number of slots, and each ad's month is counted from the date the ad was last published. `activated_at` no longer drives the free allowance. See [Free allowance slots](../epic-3/PLAN.md#free-allowance-slots).
10. Terms of Use and Privacy Policy are Admin-managed versioned documents (see E1-06 and E1-05). Each acceptance stores the version of each document, the time and the language shown. Asking existing users to accept a new version is not in Release 1.
11. A person who finds their mobile number taken contacts the Admin. An Admin with the permission users.release_mobile can release a number from the dashboard, and the action is audited. It works on pending and active accounts.
12. Releasing a number removes it from the account: the Admin never types a number for the user. The user gets an email, and the system raises a MobileReleased event for later epics. Until the user adds a number again (account details, E1-10), the backend refuses to create an ad for that user (same rule as E1-02), and everything else keeps working. The in-app notice and what happens to the user's running ads are handled in the ads epic.

## Endpoints

| Method and path | Request | Response |
|---|---|---|
| `POST /api/v1/auth/register` | `email`, `mobile`, `password`, `accepted_terms` (true), `captcha_token`, optional `locale` | 201, `{status: "pending", email}`; sends a code |
| `POST /api/v1/auth/verify-email` | `email`, `code` | 200, access token in body, refresh cookie; user becomes active |
| `POST /api/v1/auth/resend-code` | `email`, `purpose=registration` | 204; error `meta.retry_after` when too early |
| `POST /api/v1/admin/users/{user}/release-mobile` | none (permission `users.release_mobile`) | 200 `{mobile: null}` |

## Tables and columns

- `users`: `id`, `email` (unique), `mobile` (unique, nullable, `+20XXXXXXXXXX`), `password`, `status` (pending, active, suspended), `locale`, `activated_at`, `tokens_valid_after`, `pending_expires_at`, timestamps.
- `verification_codes` (shared, see E1-03): `purpose=registration`.
- `legal_acceptances`: `user_id`, `legal_document_id`, `legal_document_version_id`, `accepted_at`, `language`.

## Error codes

`validation.failed`, `auth.registrations_disabled`, `auth.captcha_failed`, `auth.code_invalid`, `auth.code_expired`, `auth.code_burned`, `auth.too_many_requests` (with `meta.retry_after`), `identity.email_taken`, `identity.mobile_taken`, `identity.arabic_digits_not_allowed`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-01-01 | 1 | Feature | `test_TC_E1_01_01_registration_requires_terms_acceptance` |
| TC-E1-01-02 | 2 | Feature | `test_TC_E1_01_02_email_is_trimmed_lowercased_and_unique` |
| TC-E1-01-03 | 3 | Unit | `test_TC_E1_01_03_mobile_is_cleaned_to_canonical_form` |
| TC-E1-01-04 | 3 | Feature | `test_TC_E1_01_04_arabic_digits_are_refused_with_message` |
| TC-E1-01-05 | 3 | Feature | `test_TC_E1_01_05_duplicate_mobile_is_refused` |
| TC-E1-01-06 | 4 | Feature | `test_TC_E1_01_06_password_rules_and_common_passwords` |
| TC-E1-01-07 | 5 | Feature | `test_TC_E1_01_07_captcha_failure_is_refused` (Http::fake) |
| TC-E1-01-08 | 5 | Feature | `test_TC_E1_01_08_ip_limit_of_10_code_emails_per_hour` |
| TC-E1-01-09 | 6 | Feature | `test_TC_E1_01_09_valid_wrong_expired_and_repeated_codes` |
| TC-E1-01-10 | 6 | Feature | `test_TC_E1_01_10_code_burned_after_three_wrong_attempts` |
| TC-E1-01-11 | 6 | Feature | `test_TC_E1_01_11_old_code_fails_after_resend` |
| TC-E1-01-12 | 6 | Feature | `test_TC_E1_01_12_resend_waits_60_seconds_and_3_per_hour` |
| TC-E1-01-13 | 7 | manual | Code screen: email shown, Edit email, countdown, Spam hint, typo suggestion (FE) |
| TC-E1-01-14 | 8 | Integration | `test_TC_E1_01_14_pending_account_purged_after_48_hours` |
| TC-E1-01-15 | 8 | Feature | `test_TC_E1_01_15_registering_again_updates_pending_account` |
| TC-E1-01-16 | 9 | Acceptance | `test_TC_E1_01_16_correct_code_activates_and_signs_in` |
| TC-E1-01-17 | 10 | Feature | `test_TC_E1_01_17_acceptance_stores_versions_time_and_language` |
| TC-E1-01-18 | 11 | Feature | `test_TC_E1_01_18_release_mobile_requires_permission_and_is_audited` |
| TC-E1-01-19 | 12 | Feature | `test_TC_E1_01_19_release_frees_number_emails_user_and_raises_event` |
| TC-E1-01-20 | 12 | Unit | `test_TC_E1_01_20_number_missing_state` |

Extra cases (D33):

| Id | Case | Suite | Test name |
|---|---|---|---|
| TC-E1-01-21 | Two registrations with the same email or mobile at the same moment give a clean error, not a 500 | Integration | `test_TC_E1_01_21_concurrent_duplicate_registration_is_clean_error` |
| TC-E1-01-22 | Registration refused when `registrations_enabled` is off | Feature | `test_TC_E1_01_22_registration_refused_when_switch_off` |
| TC-E1-01-23 | An expired pending email or mobile is freed at once | Feature | `test_TC_E1_01_23_expired_pending_identity_is_freed` |
