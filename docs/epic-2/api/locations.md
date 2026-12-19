# Locations API reference (Epic 2)

Governorates and areas, the public list, and the user's own area. Base path `/api/v1`. Written from the controllers, FormRequests, Resources and tests of the `Locations` module and the `PUT /me/area` endpoint of `Identity`; the live reference is Scalar at `/docs/api` (see `README.md`).

Admin endpoints need a bearer token of an Admin with `locations.manage` and a changed initial password. Every success answer uses the envelope `{success, data, meta?, message?, request_id}`; answers with nothing to return are `200` with `data: null` and a translated `message` (`Accept-Language`, `ar` default). There is no `204`.

## Errors every endpoint can return

| HTTP | Code | When |
| --- | --- | --- |
| 401 | `auth.unauthenticated` | Missing, expired or invalid bearer token (Admin routes and `PUT /me/area`). |
| 403 | `auth.forbidden` | The Admin lacks `locations.manage`. |
| 403 | `auth.password_change_required` | The Admin must change the initial password first. |
| 404 | `http.not_found` | The `{location}` id in the path does not exist. |
| 422 | `validation.failed` | A body field is missing or malformed (`errors` lists the fields). |
| 429 | `http.too_many_requests` | The rate limit was hit (`meta.retry_after` in seconds). |

## Business rules in one place

- Two levels: a governorate (no parent) and an area (parent is a governorate). An area cannot have areas.
- Names: Arabic is required, English is optional and falls back to Arabic in public lists.
- Hide: a hidden location leaves the public list; a hidden governorate hides all its areas. Accounts and ads that already use it keep it. Nobody can newly choose a hidden area. Since Epic 7 D14 (2026-12-20) an ad in a hidden area or governorate is not shown to visitors (not in search, ad page 404); the owner still sees it. Hiding a location with live ads first warns the Admin with the count (Epic 7 D17, built in Epic 7).
- Remove: refused while the location has areas or anything uses it (an account today; ads join in Epic 3). Hide it instead.
- Seeded data: `LocationsSeeder` adds 27 governorates with areas as editable sample reference data.
- The tree is cached and every write clears the cache.

---

## GET /admin/locations

List the location tree.

- Permission: `locations.manage`.
- Purpose: every governorate with its areas, hidden ones included.
- Request: no body.

Response `200`:

```json
{
  "success": true,
  "data": [
    {
      "id": 5,
      "name": { "ar": "القاهرة", "en": "Cairo" },
      "position": 1,
      "is_hidden": false,
      "areas": [
        { "id": 28, "name": { "ar": "مدينة نصر", "en": "Nasr City" }, "position": 3, "is_hidden": false },
        { "id": 29, "name": { "ar": "المعادي", "en": null }, "position": 4, "is_hidden": true }
      ]
    }
  ],
  "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_01_admin_manages_governorates_and_areas`, `test_t_c_e2_07_04_hidden_locations_leave_the_public_tree`, `test_t_c_e2_07_08_locations_need_a_signed_in_admin`, `test_the_cached_tree_is_cleared_after_every_write`).

## POST /admin/locations

Add a location.

- Permission: `locations.manage`.
- Purpose: without `parent_id` a governorate; with it an area of that governorate. It goes last among its siblings. Audited as `location.created`.

Request:

```json
{ "name": { "ar": "مدينة نصر", "en": "Nasr City" }, "parent_id": 5 }
```

Response `201`:

```json
{
  "success": true,
  "data": { "id": 28, "parent_id": 5, "name": { "ar": "مدينة نصر", "en": "Nasr City" }, "position": 3, "is_hidden": false },
  "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154"
}
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `parent_id` unknown, or a name over 100 characters. |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |
| 422 | `locations.invalid_parent` | `parent_id` is an area, not a governorate. |

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_01_admin_manages_governorates_and_areas`, `test_t_c_e2_07_01_new_locations_go_last_and_reorder_changes_the_order`, `test_t_c_e2_07_01_arabic_name_is_required`, `test_t_c_e2_07_02_area_parent_must_be_a_governorate`, `test_t_c_e2_07_08_location_writes_are_audited_and_need_locations_manage`).

## PATCH /admin/locations/{location}

Rename a location.

- Permission: `locations.manage`.
- Purpose: replace the Arabic and English names. Parent, position and visibility do not change. Audited as `location.updated`.

Request:

```json
{ "name": { "ar": "مدينة نصر", "en": "Nasr City" } }
```

Response `200`: the location (same shape as the add answer).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |
| 422 | `validation.failed` | `name` is not an object, or a name is over 100 characters. |

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_01_admin_manages_governorates_and_areas`, `test_t_c_e2_07_01_arabic_name_is_required`, `test_t_c_e2_07_08_location_writes_are_audited_and_need_locations_manage`).

## PUT /admin/locations/reorder

Reorder sibling locations.

- Permission: `locations.manage`.
- Purpose: `ids` must be exactly the current locations under `parent_id` (`null` for governorates). Audited as `location.reordered`.

Request:

```json
{ "parent_id": 5, "ids": [29, 28, 30] }
```

Response `200`:

```json
{ "success": true, "data": null, "message": "تمت إعادة ترتيب المواقع.", "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `ids` is not exactly the current sibling list (`errors.ids`), or `parent_id` is unknown. |

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_01_new_locations_go_last_and_reorder_changes_the_order`, `test_t_c_e2_07_01_reorder_needs_exactly_the_current_siblings`).

## POST /admin/locations/{location}/hide

Hide a location.

- Permission: `locations.manage`.
- Purpose: take the location (and, for a governorate, all its areas) out of the public list. Saved accounts and ads keep it. Repeating the call changes and audits nothing. Audited as `location.hidden`.

Request: no body.

Response `200`:

```json
{
  "success": true,
  "data": { "id": 28, "parent_id": 5, "name": { "ar": "مدينة نصر", "en": "Nasr City" }, "position": 3, "is_hidden": true },
  "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_04_hidden_locations_leave_the_public_tree`, `test_t_c_e2_07_08_location_writes_are_audited_and_need_locations_manage`), `tests/Feature/Identity/AccountDetailsTest.php` (`test_t_c_e2_07_06_account_area_must_be_a_visible_area`).

## POST /admin/locations/{location}/show

Show a hidden location.

- Permission: `locations.manage`.
- Purpose: put the location back in the public list. Repeating the call changes and audits nothing. Audited as `location.shown`.

Request: no body.

Response `200`: the location with `"is_hidden": false` (same shape as the add answer).

Errors: only the common ones.

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_04_hidden_locations_leave_the_public_tree`, `test_t_c_e2_07_08_location_writes_are_audited_and_need_locations_manage`).

## DELETE /admin/locations/{location}

Remove a location.

- Permission: `locations.manage`.
- Purpose: delete a location that has no areas and is not used. A user choosing the area between the check and the delete is also answered with `locations.in_use`. Audited as `location.removed`.

Request: no body.

Response `200`:

```json
{ "success": true, "data": null, "message": "تم حذف الموقع.", "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 409 | `locations.in_use` | The location has areas, or an account (later also an ad) uses it. |

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_03_used_or_parent_location_cannot_be_removed`, `test_a_user_choosing_the_area_during_removal_still_gets_in_use`, `test_the_location_usage_binding_is_the_user_check`).

## GET /locations

List locations (public).

- Permission: public, no token.
- Purpose: the visible governorates with their visible areas for the app. `name` is plain text in the request language (Arabic when English is missing). Use an area `id` for `PUT /me/area`.
- Request: no body. Header `Accept-Language: ar` or `en`.

Response `200`:

```json
{
  "success": true,
  "data": [
    { "id": 5, "name": "القاهرة", "areas": [ { "id": 28, "name": "مدينة نصر" } ] }
  ],
  "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154"
}
```

Errors: only `429 http.too_many_requests`.

Tests: `tests/Feature/Locations/LocationsEndpointTest.php` (`test_t_c_e2_07_04_hidden_locations_leave_the_public_tree`), `tests/Integration/Locations/LocationsSeederTest.php` (`test_t_c_e2_07_07_seeder_adds_27_governorates_with_areas`, `test_t_c_e2_07_07_seeder_can_run_again_without_duplicates`).

## PUT /me/area

Set or clear my area (signed-in user; tag Identity in Scalar).

- Permission: a signed-in user (user bearer token). No Admin permission.
- Purpose: send `area_id` (an area from `GET /locations`) or `null` to clear it. The field must be present. An area the Admin hid later stays on the account and sending it again is accepted; a hidden area, a governorate or an unknown id cannot be newly chosen. The answer is the account with `area` and its governorate in the request language.

Request:

```json
{ "area_id": 28 }
```

Response `200`:

```json
{
  "success": true,
  "data": {
    "id": 104,
    "email": "mona@example.com",
    "mobile": "+201001234567",
    "mobile_missing": false,
    "locale": "ar",
    "area": { "id": 28, "name": "مدينة نصر", "governorate": { "id": 5, "name": "القاهرة" } }
  },
  "request_id": "4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154"
}
```

| HTTP | Code | When |
| --- | --- | --- |
| 401 | `auth.unauthenticated` | No valid user token. |
| 422 | `validation.failed` | `area_id` missing, not an integer, or below 1. |
| 422 | `locations.must_be_area` | `area_id` is a governorate, hidden, under a hidden governorate, or does not exist (`errors.area_id`). |

Tests: `tests/Feature/Identity/AccountDetailsTest.php` (`test_t_c_e2_07_05_user_sets_and_clears_their_area`, `test_t_c_e2_07_06_account_area_must_be_a_visible_area`).

---

## Documentation guard tests

- `tests/System/ApiDocumentationTest.php`: every Locations route and `PUT /me/area` has a summary, a tag, a permission line, a covering-tests line, one success response with an example and no `204`, a request body where it takes one, and its business-rule error codes.
- `tests/System/Epic2ApiExamplesTest.php`: the response examples keep the keys of the real responses.
