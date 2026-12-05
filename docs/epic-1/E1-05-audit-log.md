# E1-05 Audit log

ClickUp: https://app.clickup.com/t/123nktk117b (updated 2026-12-03). Stages: S5a (mechanism), S11 (wiring, endpoint). Tickets: #7, #16.

User story: As an Admin, I want sensitive actions recorded, so that I can answer who did what and when.

## Acceptance criteria (word for word)

1. Release 1 coverage: payment approvals and rejections; ad approvals, rejections, suspensions and category moves; package changes; setting changes (payment method details included); placement overrides; subscription gifts; changes to roles and permissions and their assignment to users; account suspension and reactivation; coupon creation, edit and disable; publishing a new version of the Terms or the Privacy Policy; releasing a mobile number; review approvals and rejections (one entry per review in bulk actions); Admin sign-ins (success and failure) and backup code use; any deletion made by an Admin.
2. Not in the audit log: ordinary user edits to their own ads (that is the ad's history).
3. Each entry has: who (id plus a copy of name and email at that time), actor type (Admin or system job), what, the target, the time, the old and new values when something changed, the reason when one exists (for example a rejection reason), and IP address and device.
4. Secrets are never stored in values. Emails and mobile numbers are partly masked in values.
5. The entry is written in the same database transaction as the action. Entries cannot be edited or deleted: no screen or endpoint can change them, the log model refuses updates and deletes in code, and no edit or delete capability will be built. Decision 2026-12-03: no database triggers or database privileges are used in Release 1, so the protection is in the application only.
6. The screen has filters by who, action type, target and date range (Cairo days), is protected by the permission audit.view, and shows old and new values in a readable way with Arabic field names. Entries are kept forever in Release 1.
7. Coverage rule: E1-05 is done when the mechanism works and is used by the actions that exist in Epic 1. Every later epic is not done until its sensitive actions write audit entries, with tests. The audit mechanism is built before the first action that needs it, so most Sprint 1 actions (role changes, Admin sign-ins) write entries from the start; any action built before it is connected first thing in Sprint 2.
8. Accepted risk: automated backups are outside Release 1, so the audit log is protected from edits through the application but not from loss, and not from a person with direct database access.

## Endpoints

| Method and path | Permission | Notes |
|---|---|---|
| `GET /api/v1/admin/audit-logs` | `audit.view` | filters `actor`, `action`, `target_type`, `target_id`, `from`, `to` (Cairo dates), `page`, `per_page` |

No other audit route exists.

## Tables and columns

`activity_log` (from activitylog, extended): `actor_type` (admin, system), `actor_id`, `actor_name`, `actor_email`, `event`, `subject_type`, `subject_id`, `properties` (old, new, masked), `reason`, `ip`, `device`, `created_at`.

## Error codes

`authz.forbidden`, `validation.failed`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-05-01 | 1 | Acceptance | `test_TC_E1_05_01_each_existing_action_leaves_one_entry` |
| TC-E1-05-02 | 2 | manual | Ordinary user edits are not audited (review) |
| TC-E1-05-03 | 3 | Feature | `test_TC_E1_05_03_entry_has_actor_snapshot_target_values_reason_ip_device` |
| TC-E1-05-04 | 4 | Unit | `test_TC_E1_05_04_secrets_never_stored_and_email_mobile_masked` |
| TC-E1-05-05 | 5 | Integration | `test_TC_E1_05_05_rolled_back_action_leaves_no_entry` |
| TC-E1-05-06 | 5 | Unit | `test_TC_E1_05_06_audit_model_refuses_update_and_delete` |
| TC-E1-05-07 | 5 | System | `test_TC_E1_05_07_no_route_changes_an_audit_entry` |
| TC-E1-05-08 | 6 | Feature | `test_TC_E1_05_08_filters_by_actor_action_target` |
| TC-E1-05-09 | 6 | Feature | `test_TC_E1_05_09_date_filter_uses_cairo_days` |
| TC-E1-05-10 | 6 | Feature | `test_TC_E1_05_10_requires_audit_view_and_shows_arabic_field_names` |
| TC-E1-05-11 | 7 | Acceptance | `test_TC_E1_05_11_admin_sign_in_and_role_changes_write_entries` |
| TC-E1-05-12 | 8 | manual | Risk accepted by the PO (recorded in ADR 0004) |
