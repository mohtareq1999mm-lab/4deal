# E1-06 Admin settings

ClickUp: https://app.clickup.com/t/123nktk117c. Stages: S5b (core), S12 (endpoints). Tickets: #8, #17.

User story: As an Admin, I want to change platform settings from the dashboard, so that routine changes do not need a developer.

## Acceptance criteria (word for word)

1. Every setting is defined in code with a key, a type, a default value, minimum and maximum limits, a permission and a rule for what it applies to. The Admin can change values only inside the limits. The default makes the system work even when the database has no value. Release 1 settings: hours at the top of a category (1 to 720, default 24); default maximum images per ad (1 to 30, default 10, each category can override); maximum image size in MB (1 to 20, default 5); maximum video upload size in MB (5 to 200, default 50); invoice signature image (PNG or JPG, none by default); payment methods (details and enabled or not, own permission); support email and WhatsApp number; Google sign-in on/off and new registrations on/off (default on). The free ads allowance (number, duration, monthly renewal) is registered in the packages epic.
2. Every change is audited.
3. Payment method details (numbers and accounts) have their own permission settings.update_payment_methods, are audited with old and new values, and every change sends an email alert to all Super Admins.
4. Settings permissions are separate: settings.view, settings.update, settings.update_payment_methods.
5. What a change applies to: top-of-category hours apply to placements that start after the change; media limits do not change published ads and apply the next time an ad is added or edited; an invoice keeps the signature it had when it was issued.
6. The invoice signature image accepts PNG and JPG only, with a size limit (no SVG).
7. The frontend reads limits (for example maximum images) from the API and never hardcodes them. The backend is the reference.
8. A changed value is seen by the web, the queue workers and the scheduled jobs without a restart or release.
9. Kill switches in the dashboard: Google sign-in on/off and new registrations on/off.
10. Not in the dashboard (stays in .env or code): secrets, server-specific values, the time zone, and the security limits for codes, attempts and IP addresses.
11. The Terms of Use and the Privacy Policy are two fixed pages that the Admin edits (no create or delete). Editing happens in a draft, and pressing Publish creates a new locked version that is never edited again. Each version stores the full text in Arabic and English. User acceptances point to the version (see E1-01). Publishing is audited. Arabic is the legal reference (to confirm with legal).

## Endpoints

| Method and path | Permission |
|---|---|
| `GET /api/v1/admin/settings` | `settings.view` |
| `PUT /api/v1/admin/settings/{key}` | `settings.update` (payment methods: `settings.update_payment_methods`) |
| `POST /api/v1/admin/settings/invoice-signature` | `settings.update` (PNG or JPG) |
| `GET /api/v1/settings/public` | none; returns the limits the frontend needs |
| `GET /api/v1/admin/legal-documents/{terms|privacy}` | `settings.view` |
| `PUT /api/v1/admin/legal-documents/{type}/draft` | `legal.edit` |
| `POST /api/v1/admin/legal-documents/{type}/publish` | `legal.publish` |
| `GET /api/v1/legal-documents/{type}` | none; the published version |

## Tables and columns

- `settings`: `key` (unique), `value` (JSON), `updated_by`, timestamps. Only changed values are stored.
- `legal_documents`: `type` (terms, privacy).
- `legal_document_versions`: `legal_document_id`, `number`, `status` (draft, published), `content` (JSON ar/en), `published_at`.
- `legal_acceptances`: see E1-01.

## Error codes

`settings.out_of_limits`, `settings.unknown_key`, `settings.invalid_image`, `legal.version_locked`, `authz.forbidden`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-06-01 | 1 | Unit | `test_TC_E1_06_01_missing_value_returns_default` |
| TC-E1-06-02 | 1 | Feature | `test_TC_E1_06_02_value_outside_limits_is_refused` |
| TC-E1-06-03 | 2 | Feature | `test_TC_E1_06_03_every_change_is_audited` |
| TC-E1-06-04 | 3 | Feature | `test_TC_E1_06_04_payment_change_alerts_all_super_admins` |
| TC-E1-06-05 | 4 | Feature | `test_TC_E1_06_05_settings_permissions_are_separate` |
| TC-E1-06-06 | 5 | manual | Applies-to rules are checked in the ads and packages epics |
| TC-E1-06-07 | 6 | Feature | `test_TC_E1_06_07_svg_upload_is_refused` |
| TC-E1-06-08 | 7 | Feature | `test_TC_E1_06_08_public_endpoint_returns_limits` |
| TC-E1-06-09 | 8 | Integration | `test_TC_E1_06_09_changed_value_seen_by_queued_job_without_restart` |
| TC-E1-06-10 | 9 | Feature | `test_TC_E1_06_10_kill_switches_default_on_and_can_be_turned_off` |
| TC-E1-06-11 | 10 | manual | Review: no secret or security limit is a setting |
| TC-E1-06-12 | 11 | Feature | `test_TC_E1_06_12_publish_creates_locked_version` |
| TC-E1-06-13 | 11 | Feature | `test_TC_E1_06_13_published_version_cannot_be_edited` |
| TC-E1-06-14 | 11 | Feature | `test_TC_E1_06_14_publishing_is_audited` |
