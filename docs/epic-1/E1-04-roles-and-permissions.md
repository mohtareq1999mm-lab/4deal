# E1-04 Roles and permissions

ClickUp: https://app.clickup.com/t/123nktk117a. Stage: S7. Ticket: #11.

User story: As an Admin, I want roles and permissions for every part of the system, so that each person only does their own job.

## Acceptance criteria (word for word)

1. Every backend action has its own permission, named resource.action (for example payments.approve, ads.suspend, users.assign_roles). It is one permission per action, not one per Admin area.
2. A role is a set of permissions, created by the Admin from the dashboard. Role names and permission display names are Arabic only in Release 1 (permission display names live in translation files, the technical name never changes).
3. A user can hold more than one role, and the user's permissions are the sum of all their roles.
4. The backend checks permissions on every request. The frontend hides what is not allowed, using the permission list returned for the signed-in user.
5. A CI test fails if any Admin route has no permission. Exceptions are listed explicitly.
6. Changing a role or its permissions takes effect immediately.
7. Safeguards: managing roles is its own permission, separate from managing users, and only Super Admin has it by default. Nobody can edit their own roles, nobody can grant a permission they do not hold, and the last Super Admin cannot be removed or demoted.
8. Super Admin automatically receives every new permission.

Note: in this project "user" in criteria 3 and 7 means an Admin; roles belong to Admins only (ADR 0002).

## Endpoints (all under `/api/v1/admin`, guard `admin`)

| Method and path | Permission |
|---|---|
| `GET roles`, `GET roles/{role}` | `roles.manage` |
| `POST roles`, `PUT roles/{role}`, `DELETE roles/{role}` | `roles.manage` |
| `PUT roles/{role}/permissions` | `roles.manage` |
| `PUT admins/{admin}/roles` | `admins.assign_roles` |
| `GET permissions` | `roles.manage` |
| `GET me/permissions` | any signed-in Admin (allow-list) |

## Tables

`roles`, `permissions`, `role_has_permissions`, `model_has_roles` (from `spatie/laravel-permission`, guard `admin`).

## Error codes

`authz.forbidden` (403), `authz.cannot_edit_own_roles`, `authz.cannot_grant_unheld_permission`, `authz.last_super_admin`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-04-01 | 1 | Unit | `test_TC_E1_04_01_permission_names_follow_resource_action` |
| TC-E1-04-02 | 2 | Feature | `test_TC_E1_04_02_admin_creates_role_with_arabic_name` |
| TC-E1-04-03 | 3 | Feature | `test_TC_E1_04_03_permissions_are_sum_of_roles` |
| TC-E1-04-04 | 4 | Feature | `test_TC_E1_04_04_admin_without_permission_gets_403_envelope` |
| TC-E1-04-05 | 4 | Feature | `test_TC_E1_04_05_me_permissions_lists_permissions` |
| TC-E1-04-06 | 5 | System | `test_TC_E1_04_06_every_admin_route_has_permission_middleware` |
| TC-E1-04-07 | 6 | Feature | `test_TC_E1_04_07_role_change_takes_effect_immediately` |
| TC-E1-04-08 | 7 | Feature | `test_TC_E1_04_08_cannot_edit_own_roles` |
| TC-E1-04-09 | 7 | Feature | `test_TC_E1_04_09_cannot_grant_unheld_permission` |
| TC-E1-04-10 | 7 | Feature | `test_TC_E1_04_10_last_super_admin_cannot_be_removed_or_demoted` |
| TC-E1-04-11 | 7 | Feature | `test_TC_E1_04_11_role_management_is_separate_permission` |
| TC-E1-04-12 | 8 | Integration | `test_TC_E1_04_12_permissions_sync_gives_new_permissions_to_super_admin` |
