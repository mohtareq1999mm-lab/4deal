# E2-07 Locations

ClickUp: [E2-07 Locations](https://app.clickup.com/t/123nktk117n) (read 2026-12-06). Stage: S9. Decisions: D28 to D30.

User story: As a user, I want to choose where my ad is, so that nearby buyers find it.

## Acceptance criteria (word for word)

1. The Admin manages a location tree, for example governorate then area.
2. The account stores an area and each ad stores a location.
3. Street, building and apartment are ordinary fields that the Admin adds per category.

## Design

- Module `Locations`. Table `locations`: `id`, `parent_id` (null = governorate), `name` (ar required, en optional), `position`, `hidden_at`, timestamps. Two levels only: an area's parent must be a governorate (422 `locations.invalid_parent`).
- Removal only when unused: no children, no user with that area, no ad (`LocationUsage` interface, default "unused", Epic 3 binds the real one). Else 409 `locations.in_use`.
- `users.area_id` (nullable, foreign key, restrict on delete). Must be an area: 422 `locations.must_be_area`. A hidden area can stay on an account but cannot be newly chosen.
- `LocationsSeeder`: the 27 governorates with 3 to 6 well-known areas each, marked as sample data. Called from `DatabaseSeeder`.
- Criterion 3 needs no code: the Admin adds `short_text` fields (E2-03).
- Ad location (criterion 2, second half) is stored by Epic 3, which uses `LocationRules::assertArea($id)`.

## Endpoints

Admin (guard `admin`, permission `locations.manage`):

| Method and path | Body | Result |
|---|---|---|
| `GET /api/v1/admin/locations` | | Whole tree, hidden included |
| `POST /api/v1/admin/locations` | `name[ar]`, `name[en]`, `parent_id` | 201 |
| `PATCH /api/v1/admin/locations/{location}` | `name[ar]`, `name[en]` | The location |
| `PUT /api/v1/admin/locations/reorder` | `parent_id`, `ids` | 204 |
| `POST /api/v1/admin/locations/{location}/hide` and `/show` | | The location |
| `DELETE /api/v1/admin/locations/{location}` | | 204 |

Public and user:

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/locations` | none | Visible tree in the request language |
| `PUT /api/v1/me/area` | `api` | `area_id` (nullable to clear); returns the account with `area` |

## Frontend contract

```json
{"id": 1, "name": "القاهرة", "areas": [{"id": 30, "name": "مدينة نصر"}, {"id": 31, "name": "مصر الجديدة"}]}
```

Account response gains `"area": {"id": 30, "name": "مدينة نصر", "governorate": {"id": 1, "name": "القاهرة"}}` or `null`. The ad form preselects the account's area.

## UI notes

Two-step picker (governorate, then area) in the account screen and the ad form; admin tree screen with add, rename, reorder, hide and remove (disabled with a reason when in use).

## Error codes (new)

`locations.invalid_parent` (422), `locations.must_be_area` (422), `locations.in_use` (409).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-07-01 | 1 | Feature | `test_TC_E2_07_01_admin_manages_governorates_and_areas` |
| TC-E2-07-02 | 1 | Feature | `test_TC_E2_07_02_area_parent_must_be_a_governorate` |
| TC-E2-07-03 | 1 | Feature | `test_TC_E2_07_03_used_location_cannot_be_removed` |
| TC-E2-07-04 | 1 | Feature | `test_TC_E2_07_04_hidden_locations_leave_the_public_tree` |
| TC-E2-07-05 | 2 | Feature | `test_TC_E2_07_05_user_sets_and_clears_their_area` |
| TC-E2-07-06 | 2 | Feature | `test_TC_E2_07_06_account_area_must_be_a_visible_area` |
| TC-E2-07-07 | 1 | Integration | `test_TC_E2_07_07_seeder_adds_27_governorates_with_areas` |
| TC-E2-07-08 | all | Feature | `test_TC_E2_07_08_location_writes_are_audited_and_need_locations_manage` |
| TC-E2-07-09 | 3 | manual | Street, building and apartment added as short text fields (E2-03) |
| TC-E2-07-10 | 2 | manual (Epic 3) | Filter ads by location |
