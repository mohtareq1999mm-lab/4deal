# E1-12 First Admin and Admin accounts

ClickUp: https://app.clickup.com/t/123nktk12qm (updated 2026-12-03). Stage: S8. Tickets: #9, #10, #12.

User story: As the owner, I want a safe way to create the first Admin and add more Admins, so that the dashboard can be used from the first day.

## Acceptance criteria (word for word)

1. At installation a first Super Admin is created from values in .env. The first sign-in forces a new password and creates the 8 backup codes (E1-03).
2. Other Admins are created by invitation. The invited person sets a password with a code sent to the invited email (valid 10 minutes, same code rules; the invited person can request a new code when opening the invitation) and then gets their backup codes. The permission is admins.invite.
3. An Admin can be deactivated (signed out within 1 minute). The last Super Admin cannot be deactivated.
4. An Admin can regenerate backup codes, and the old ones stop working.
5. A list of Admins shows name, email, status and roles, with the invite and deactivate actions.
6. All of these actions are audited.

## Endpoints (guard `admin`)

| Method and path | Permission |
|---|---|
| `php artisan admin:create-first` (reads `.env`) | none, runs once |
| `POST /api/v1/admin/admins/invitations` (`email`, `name`, `roles`) | `admins.invite` |
| `POST /api/v1/admin/invitations/code` (`invitation`) | public; asks for a new code |
| `POST /api/v1/admin/invitations/accept` (`invitation`, `code`, `password`) | public; returns backup codes |
| `POST /api/v1/admin/admins/{admin}/deactivate` | `admins.deactivate` |
| `GET /api/v1/admin/admins` | `admins.view` |
| `POST /api/v1/admin/auth/backup-codes/regenerate` | any signed-in Admin |
| `POST /api/v1/admin/auth/change-password` (forced first sign-in) | any signed-in Admin |

## Tables and columns

`admins`: `name`, `email` (unique), `password`, `status` (active, deactivated), `must_change_password`, `tokens_valid_after`, `invited_by`. `admin_backup_codes`, `verification_codes` (purpose `admin_invitation`).

## Error codes

`auth.code_invalid`, `auth.code_expired`, `auth.code_burned`, `authz.last_super_admin`, `authz.forbidden`, `auth.account_deactivated`, `auth.password_change_required`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-12-01 | 1 | Integration | `test_TC_E1_12_01_first_super_admin_created_from_env_once` |
| TC-E1-12-02 | 1 | Feature | `test_TC_E1_12_02_first_sign_in_forces_password_change_and_creates_8_backup_codes` |
| TC-E1-12-03 | 2 | Feature | `test_TC_E1_12_03_invitation_code_rules_10_minutes_and_new_code` |
| TC-E1-12-04 | 2 | Feature | `test_TC_E1_12_04_invitation_needs_admins_invite_permission` |
| TC-E1-12-05 | 3 | Feature | `test_TC_E1_12_05_deactivated_admin_refused_within_1_minute` |
| TC-E1-12-06 | 3 | Feature | `test_TC_E1_12_06_last_super_admin_cannot_be_deactivated` |
| TC-E1-12-07 | 4 | Feature | `test_TC_E1_12_07_regenerated_backup_codes_replace_old_ones` |
| TC-E1-12-08 | 4 | Feature | `test_TC_E1_12_08_used_backup_code_fails_second_time` |
| TC-E1-12-09 | 5 | Feature | `test_TC_E1_12_09_admins_list_shows_name_email_status_roles` |
| TC-E1-12-10 | 6 | Feature | `test_TC_E1_12_10_admin_actions_are_audited` |
