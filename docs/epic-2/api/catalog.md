# Catalog API reference (Epic 2)

Categories, category fields and options, the field type library and the public form schema. Base path `/api/v1`. This page is written from the controllers, FormRequests, Resources and tests of the `Catalog` module; the live reference is Scalar at `/docs/api` (see `README.md`).

Every Admin endpoint needs a bearer token of an Admin with the permission `categories.manage` and a changed initial password. Every success answer uses the envelope `{success, data, meta?, message?, request_id}`; answers with nothing to return are `200` with `data: null` and a `message` in the `Accept-Language` language (`ar` default, or `en`). There is no `204`.

## Errors every endpoint can return

| HTTP | Code | When |
| --- | --- | --- |
| 401 | `auth.unauthenticated` | Missing, expired or invalid bearer token (Admin routes). |
| 403 | `auth.forbidden` | The Admin lacks `categories.manage`. |
| 403 | `auth.password_change_required` | The Admin must change the initial password first. |
| 404 | `http.not_found` | The `{category}`, `{field}` or `{option}` id in the path does not exist. |
| 422 | `validation.failed` | A body field is missing or malformed (`errors` lists the fields). |
| 429 | `http.too_many_requests` | The rate limit was hit (`meta.retry_after` in seconds). |

The tables below list only the errors that are specific to the endpoint, plus the ones that matter most.

## Business rules in one place

- Leaf rule: only a leaf subcategory (it has a parent and no children, visible, not under a hidden category) can hold ads. The tree and the form say so with `can_hold_ads`.
- Depth: categories nest to any depth up to `catalog.max_depth` (config `Modules/Catalog/config/catalog.php`, `null` means no limit). A main category is level 1.
- Hide: hiding a category hides everything under it by computation; ads are never touched. Existing ads stay editable, new ads are refused, the public tree leaves it out, the public form still answers with `can_hold_ads: false`.
- Move: only the category's own parent changes. Refused when the target is inside the moved subtree, when the target holds ads, when a category with ads goes to the top, when the deepest category would pass the max depth, and when a visible field label of the moved subtree clashes with a visible field of the new ancestors.
- Label clash: the Arabic label of a visible field must be unique among the visible fields of its category, all ancestors and all descendants. Hidden and system fields do not count. Checked on add, on label change, on show and on move.
- Inherited fields: a subcategory shows the visible fields of every ancestor first, then its own. An inherited field is changed only on the category that owns it. A field hidden on any level leaves every form below.
- System field: every main category has one system Images field (the gallery). It cannot be hidden and is not inherited as a normal field; the form returns it as `gallery`.
- Fields are never deleted, only hidden. Saved ad values are keyed by field id, so rename, reorder, hide and settings changes never touch them.
- Media limits: `max_files` and `max_size_mb` of an images or video field fall back to the public settings when empty. Category images are JPG, PNG or WebP by content, up to 2 MB.

---

## GET /admin/categories

List the category tree.

- Permission: `categories.manage`.
- Purpose: the whole tree for the Admin screen, hidden categories included (`is_hidden`, `is_hidden_by_parent`), with `can_hold_ads` and `depth`.
- Request: no body.

Response `200`:

```json
{
  "success": true,
  "data": [
    {
      "id": 3,
      "parent_id": null,
      "name": { "ar": "إلكترونيات", "en": "Electronics" },
      "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
      "position": 1,
      "is_hidden": false,
      "is_hidden_by_parent": false,
      "can_hold_ads": false,
      "depth": 1,
      "children": [
        {
          "id": 12,
          "parent_id": 3,
          "name": { "ar": "هواتف ذكية", "en": "Smartphones" },
          "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
          "position": 1,
          "is_hidden": false,
          "is_hidden_by_parent": false,
          "can_hold_ads": true,
          "depth": 2,
          "children": []
        }
      ]
    }
  ],
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_01_categories_nest_to_any_depth_up_to_max_depth`, `test_t_c_e2_01_13_admin_routes_need_a_login`), `tests/Feature/Catalog/CategoryHideRemoveTest.php` (`test_t_c_e2_01_12_only_leaf_subcategories_can_hold_ads`, `test_t_c_e2_01_16_hiding_a_category_with_descendants_hides_the_whole_subtree`), `tests/Acceptance/Catalog/CategoryFormTest.php` (`test_t_c_e2_01_14_admin_builds_a_three_level_tree_and_the_public_sees_it`).

## POST /admin/categories

Add a category (multipart).

- Permission: `categories.manage`.
- Purpose: create a main category (no `parent_id`, also gets the system Images field) or a subcategory at any depth up to `catalog.max_depth`. It goes last among its siblings. Audited as `category.created`.

Request (`multipart/form-data`; shown as fields):

```
name[ar]   = هواتف ذكية        (required, Arabic letters, max 100)
name[en]   = Smartphones       (optional, max 100)
parent_id  = 3                 (optional; missing or empty = main category)
image      = <file>            (required, JPG, PNG or WebP by content, max 2 MB)
```

Response `201`:

```json
{
  "success": true,
  "data": {
    "id": 12,
    "parent_id": 3,
    "name": { "ar": "هواتف ذكية", "en": "Smartphones" },
    "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
    "position": 2,
    "is_hidden": false,
    "is_hidden_by_parent": false
  },
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `image` missing, wrong type by content, over 2 MB, or `parent_id` unknown. |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |
| 422 | `catalog.max_depth_exceeded` | The new category would pass `catalog.max_depth`. |
| 409 | `catalog.category_has_ads` | The parent holds ads, so it cannot get subcategories. |
| 500 | `server.error` | The image file could not be stored. |

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_01_categories_nest_to_any_depth_up_to_max_depth`, `test_t_c_e2_01_01_null_max_depth_allows_a_deep_chain`, `test_t_c_e2_01_02_arabic_name_and_image_are_required`, `test_t_c_e2_01_03_image_is_checked_by_content_and_size_and_stored_on_media_disk`, `test_t_c_e2_01_11_category_with_ads_cannot_get_children`, `test_t_c_e2_01_13_every_write_is_audited_and_needs_categories_manage`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_05_main_category_gets_a_system_images_field_that_cannot_be_hidden`), `tests/Integration/Catalog/CategoryWritesTest.php` (`test_t_c_e2_01_03_a_failed_write_leaves_no_row_and_no_file`, `test_t_c_e2_01_11_unknown_parent_is_refused_inside_the_transaction`).

## PATCH /admin/categories/{category}

Rename a category.

- Permission: `categories.manage`.
- Purpose: replace the Arabic and English names. Parent, position, image and visibility do not change. Audited as `category.updated`.

Request:

```json
{ "name": { "ar": "هواتف محمولة", "en": "Mobile phones" } }
```

Response `200`: the category (same shape as the add answer, `data` without children).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |
| 422 | `validation.failed` | `name` is not an object, or a name is over 100 characters. |

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_05_admin_creates_edits_and_replaces_image`, `test_t_c_e2_01_13_every_write_is_audited_and_needs_categories_manage`), `tests/Integration/Catalog/CategoryWritesTest.php` (`test_t_c_e2_01_05_rename_replace_image_and_reorder_clear_the_cached_tree`), `tests/Integration/Catalog/CategoryFormCacheTest.php` (`test_category_rename_hide_and_field_reorder_show_in_the_cached_form`).

## POST /admin/categories/{category}/image

Replace a category image (multipart).

- Permission: `categories.manage`.
- Purpose: store the new file, then delete the old one after commit. A failed delete of the old file is reported but the answer is still `200`. Audited as `category.image_replaced`.

Request (`multipart/form-data`):

```
image = <file>   (required, JPG, PNG or WebP by content, max 2 MB)
```

Response `200`: the category with the new `image_url` (same shape as the add answer).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `image` missing, wrong type by content, or over 2 MB. |
| 500 | `server.error` | The new file could not be stored (the old image stays). |

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_05_admin_creates_edits_and_replaces_image`, `test_t_c_e2_01_03_image_is_checked_by_content_and_size_and_stored_on_media_disk`, `test_t_c_e2_01_05_failed_old_image_delete_still_returns_ok_and_keeps_the_new_row`), `tests/Integration/Catalog/CategoryWritesTest.php` (`test_a_failed_audit_keeps_the_category_and_its_image`).

## PUT /admin/categories/reorder

Reorder sibling categories.

- Permission: `categories.manage`.
- Purpose: set the order of the children of one parent (or of the main categories). `ids` must be exactly the current sibling ids. Audited as `category.reordered`.

Request:

```json
{ "parent_id": 3, "ids": [14, 12, 13] }
```

Response `200`:

```json
{ "success": true, "data": null, "message": "تمت إعادة ترتيب الأقسام.", "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `ids` is not exactly the current sibling list (`errors.ids`), or `parent_id` is unknown. |

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_06_reorder_needs_the_exact_sibling_list`), `tests/Integration/Catalog/CategoryWritesTest.php` (`test_t_c_e2_01_05_rename_replace_image_and_reorder_clear_the_cached_tree`).

## POST /admin/categories/{category}/move

Move a category with its subtree.

- Permission: `categories.manage`.
- Purpose: change the parent (`null` = top). The category lands last under the new parent; moving to the current parent changes nothing. A category moved to the top gets or reuses its own system Images field. Audited as `category.moved`; the subtree-moved event fires once after commit.

Request:

```json
{ "parent_id": 3 }
```

Response `200`: the moved category (same shape as the add answer).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `parent_id` missing or unknown. |
| 422 | `catalog.invalid_parent` | The target is the category itself or one of its descendants. |
| 422 | `catalog.max_depth_exceeded` | Target depth plus the subtree height passes `catalog.max_depth`. |
| 422 | `catalog.label_taken` | A visible field label of the subtree clashes with an ancestor field of the target; `errors.labels` lists the Arabic labels, for example `["المساحة", "عدد الغرف"]`. |
| 409 | `catalog.category_has_ads` | The target holds ads, or the moved category holds ads and goes to the top. |

Tests: `tests/Feature/Catalog/CategoryMoveTest.php` (`test_t_c_e2_01_08_move_refuses_own_subtree_and_category_with_ads`, `test_t_c_e2_01_19_moving_a_subcategory_moves_three_levels_below_it`, `test_t_c_e2_01_20_descendant_links_are_unchanged_after_a_move`, `test_t_c_e2_01_21_circular_moves_are_refused`, `test_t_c_e2_01_22_move_past_max_depth_counts_the_deepest_descendant`, `test_t_c_e2_01_22_depth_at_the_limit_is_allowed`, `test_t_c_e2_01_23_category_with_ads_cannot_move_to_the_top`, `test_t_c_e2_01_24_move_with_a_label_clash_is_refused_with_the_labels`, `test_t_c_e2_01_25_move_writes_one_audit_entry_clears_the_cache_and_dispatches_one_event`, `test_t_c_e2_01_26_moving_under_a_hidden_parent_hides_the_subtree`, `test_move_needs_categories_manage_and_a_present_existing_parent`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_07_category_moved_to_the_top_gets_or_reuses_its_own_images_field`, `test_t_c_e2_04_09_main_category_moved_under_another_uses_the_new_gallery_config_and_its_own_field_is_shown_inactive`), `tests/Feature/Catalog/CategoryFormTest.php` (`test_t_c_e2_05_05_moved_subtree_gets_the_new_ancestors_fields_at_every_level`, `test_t_c_e2_05_08_fields_of_old_ancestors_leave_the_form_after_a_move`).

## POST /admin/categories/{category}/hide

Hide a category.

- Permission: `categories.manage`.
- Purpose: hide the category and, by computation, everything under it. Ads are not written to. Since Epic 7 D14 (2026-12-20) the ads under a hidden category are not shown to visitors, and hiding with live ads under it first answers 409 with the count until the Admin confirms (Epic 7 D17, built in Epic 7). Repeating the call changes and audits nothing. Audited as `category.hidden`.

Request: no body.

Response `200`:

```json
{
  "success": true,
  "data": {
    "id": 12,
    "parent_id": 3,
    "name": { "ar": "هواتف ذكية", "en": "Smartphones" },
    "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
    "position": 2,
    "is_hidden": true,
    "is_hidden_by_parent": false
  },
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoryHideRemoveTest.php` (`test_t_c_e2_01_07_hidden_category_and_its_subtree_leave_the_public_tree`, `test_t_c_e2_01_09_category_with_ads_can_be_hidden_but_not_removed`, `test_t_c_e2_01_16_hiding_a_category_with_descendants_hides_the_whole_subtree`, `test_t_c_e2_01_17_hiding_writes_nothing_to_ads`, `test_t_c_e2_01_18_hidden_leaf_refuses_new_ads_but_keeps_existing_ones`, `test_hide_and_show_are_audited_once_and_do_nothing_when_already_in_that_state`, `test_hide_show_and_remove_need_categories_manage`).

## POST /admin/categories/{category}/show

Show a hidden category.

- Permission: `categories.manage`.
- Purpose: put the category back in the public tree (descendants return unless hidden themselves). Repeating the call changes and audits nothing. Audited as `category.shown`.

Request: no body.

Response `200`: the category with `"is_hidden": false` (same shape as the hide answer).

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoryHideRemoveTest.php` (`test_t_c_e2_01_07_hidden_category_and_its_subtree_leave_the_public_tree`, `test_hide_and_show_are_audited_once_and_do_nothing_when_already_in_that_state`, `test_hide_show_and_remove_need_categories_manage`), `tests/Integration/Catalog/CategoryWritesTest.php` (`test_hide_show_and_remove_lock_the_row`).

## DELETE /admin/categories/{category}

Remove a category.

- Permission: `categories.manage`.
- Purpose: delete a category that has no subcategories and holds no ads (hide it otherwise). Its fields and options go with it by cascade and the image file is deleted (a failed delete is reported, the answer stays `200`). Audited as `category.removed`.

Request: no body.

Response `200`:

```json
{ "success": true, "data": null, "message": "تم حذف القسم.", "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 409 | `catalog.category_has_children` | The category has subcategories. |
| 409 | `catalog.category_has_ads` | The category holds ads. |

Tests: `tests/Feature/Catalog/CategoryHideRemoveTest.php` (`test_t_c_e2_01_09_category_with_ads_can_be_hidden_but_not_removed`, `test_t_c_e2_01_10_category_with_children_cannot_be_removed`, `test_remove_deletes_the_row_and_image_clears_the_cache_and_is_audited`, `test_a_failed_image_delete_is_reported_and_the_remove_still_succeeds`), `tests/Integration/Catalog/CategoryFieldWritesTest.php` (`test_deleting_a_category_removes_its_fields_and_options_by_cascade_only`).

## GET /admin/field-types

List field types.

- Permission: `categories.manage`.
- Purpose: the library of nine input types: short text, long text, number, single choice, multiple choice, yes or no, date, images, video. `name` follows `Accept-Language`; `settings` lists the setting names the type accepts; `can_be_filterable` is true for number, single choice, multiple choice and yes or no; `has_options` is true for the two choice types.
- Request: no body.

Response `200` (four of the nine types, `Accept-Language: ar`):

```json
{
  "success": true,
  "data": [
    { "key": "short_text", "name": "نص قصير", "settings": [], "can_be_filterable": false, "has_options": false },
    { "key": "number", "name": "رقم", "settings": ["min", "max", "decimals"], "can_be_filterable": true, "has_options": false },
    { "key": "single_choice", "name": "اختيار واحد", "settings": [], "can_be_filterable": true, "has_options": true },
    { "key": "video", "name": "فيديو", "settings": ["mode", "max_files", "max_size_mb"], "can_be_filterable": false, "has_options": false }
  ],
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Catalog/FieldTypesEndpointTest.php` (`test_t_c_e2_02_06_field_types_endpoint_lists_types_with_settings`, `test_t_c_e2_02_06_field_types_endpoint_needs_the_permission`), `tests/Integration/Catalog/FieldTypeTableTest.php` (`test_t_c_e2_02_01_field_types_table_holds_keys_only`, `test_t_c_e2_02_02_the_nine_first_types_are_seeded`), `tests/Unit/Catalog/FieldTypeRegistryTest.php` (`test_t_c_e2_02_04_a_new_type_needs_only_a_row_and_a_class`).

## GET /admin/categories/{category}/fields

List a category's fields (Admin view).

- Permission: `categories.manage`.
- Purpose: inherited fields first (main category down to the parent, each level in order), then the category's own, hidden ones and hidden options included. Inherited fields carry `inherited_from` and are edited on their own category. `is_active` is false only for a system field on a category that is not a main category.
- Request: no body.

Response `200`:

```json
{
  "success": true,
  "data": [
    {
      "id": 2,
      "category_id": 3,
      "field_type": "single_choice",
      "label": { "ar": "الحالة", "en": "Condition" },
      "placeholder": { "ar": null, "en": null },
      "is_required": true,
      "is_filterable": true,
      "is_system": false,
      "is_active": true,
      "is_hidden": false,
      "position": 1,
      "settings": {},
      "inherited_from": { "id": 3, "name": { "ar": "إلكترونيات", "en": "Electronics" } },
      "options": [
        { "id": 4, "name": { "ar": "جديد", "en": "New" }, "position": 1, "is_hidden": false },
        { "id": 5, "name": { "ar": "مستعمل", "en": "Used" }, "position": 2, "is_hidden": false }
      ]
    },
    {
      "id": 7,
      "category_id": 12,
      "field_type": "number",
      "label": { "ar": "سنة الصنع", "en": "Year" },
      "placeholder": { "ar": "مثال: 2020", "en": "Example: 2020" },
      "is_required": true,
      "is_filterable": true,
      "is_system": false,
      "is_active": true,
      "is_hidden": false,
      "position": 1,
      "settings": { "min": 1990, "max": 2026, "decimals": 0 },
      "inherited_from": null,
      "options": []
    }
  ],
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoryFormTest.php` (`test_t_c_e2_05_01_form_lists_ancestor_fields_top_down_then_own`, `test_t_c_e2_05_02_a_parent_field_change_reaches_every_level_below`, `test_t_c_e2_05_03_subcategory_can_add_but_not_hide_an_inherited_field`, `test_a_field_without_settings_reads_the_same_from_a_warm_cache`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_09_main_category_moved_under_another_uses_the_new_gallery_config_and_its_own_field_is_shown_inactive`), `tests/Acceptance/Catalog/CategoryFormTest.php` (`test_t_c_e2_03_11_admin_builds_a_form_and_the_public_form_shows_it_in_order`, `test_t_c_e2_05_07_three_level_inheritance_end_to_end`).

## POST /admin/categories/{category}/fields

Add a field to a category.

- Permission: `categories.manage`.
- Purpose: add a field of a library type. The type never changes afterwards. The field goes last and descendants inherit it at once. The Arabic label must not clash with a visible field above or below. `is_filterable` only for number, single choice, multiple choice and yes or no. Settings: number `min`, `max` (not below `min`), `decimals` 0 to 2; images `max_files`, `max_size_mb`; video `mode` (`upload`, `link` or `both`, required), `max_files`, `max_size_mb`. Audited as `category_field.created`.

Request:

```json
{
  "field_type": "number",
  "label": { "ar": "سنة الصنع", "en": "Year" },
  "placeholder": { "ar": "مثال: 2020", "en": "Example: 2020" },
  "is_required": true,
  "is_filterable": true,
  "settings": { "min": 1990, "max": 2026, "decimals": 0 }
}
```

Response `201`: the field (same shape as one item of the fields list, `options` empty, `inherited_from: null`).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | Unknown `field_type`, a wrong `settings` value (`errors.settings.<name>`), or a malformed flag or placeholder. |
| 422 | `validation.arabic_required` | `label.ar` missing or without Arabic letters. |
| 422 | `catalog.field_not_filterable` | `is_filterable` is true on a type that cannot be filtered. |
| 422 | `catalog.label_taken` | The Arabic label clashes with a visible field above or below; `errors.labels` lists it. |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_01_admin_adds_a_field_with_label_placeholder_flags_and_order`, `test_t_c_e2_03_02_arabic_label_is_required_english_optional`, `test_t_c_e2_03_03_only_number_choice_and_yes_no_can_be_filterable`, `test_t_c_e2_03_05_same_type_in_two_categories_with_different_labels`, `test_t_c_e2_03_06_duplicate_arabic_label_in_one_form_is_refused`, `test_t_c_e2_03_09_settings_are_checked_per_type`, `test_t_c_e2_03_10_field_and_option_writes_are_audited`, `test_settings_are_stored_as_numbers_and_patch_merges_over_stored_settings`, `test_field_routes_need_categories_manage`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_01_admin_sets_max_files_and_size_per_category`), `tests/Integration/Catalog/CategoryFieldWritesTest.php` (`test_t_c_e2_03_06_the_label_rule_covers_ancestors_and_the_whole_subtree_but_not_hidden_or_system_fields`), `tests/Unit/Catalog/NumberSettingsRulesTest.php` (`test_t_c_e2_03_09_number_settings_accept_min_max_and_decimals_from_0_to_2`, `test_t_c_e2_03_09_number_settings_refuse_min_above_max_and_bad_decimals`).

## PUT /admin/categories/{category}/fields/reorder

Reorder a category's own fields.

- Permission: `categories.manage`.
- Purpose: `ids` must be exactly the category's own field ids (hidden included). Ids of an ancestor's field or of another category are refused. Audited as `category_field.reordered`.

Request:

```json
{ "ids": [9, 7, 8] }
```

Response `200`:

```json
{ "success": true, "data": null, "message": "تمت إعادة ترتيب الحقول.", "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `ids` is not exactly the category's own field ids (`errors.ids`). |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_07_form_follows_the_set_order_after_reorder`, `test_reorder_refuses_ids_that_belong_to_another_category_or_field`).

## PATCH /admin/category-fields/{field}

Change a field.

- Permission: `categories.manage`.
- Purpose: send only what changes (`label`, `placeholder`, `is_required`, `is_filterable`, `settings`). `settings` are merged over the saved ones and a null value removes a name. `field_type` is refused (locked). A request that changes nothing writes and audits nothing. Saved ad values are untouched. Audited as `category_field.updated`.

Request:

```json
{ "label": { "ar": "سنة الإنتاج", "en": "Production year" }, "settings": { "max": 2027 } }
```

Response `200`: the field after the change (same shape as the add answer).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `field_type` sent, or a wrong `settings` value. |
| 422 | `validation.arabic_required` | `label` sent without an Arabic `label.ar`. |
| 422 | `catalog.field_not_filterable` | `is_filterable` true on a type that cannot be filtered. |
| 422 | `catalog.label_taken` | The new Arabic label clashes with a visible field above or below. |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_08_field_type_cannot_be_changed`, `test_t_c_e2_03_09_settings_are_checked_per_type`, `test_t_c_e2_03_10_field_and_option_writes_are_audited`, `test_settings_are_stored_as_numbers_and_patch_merges_over_stored_settings`, `test_patch_that_changes_nothing_writes_no_audit_entry_and_keeps_the_cache`), `tests/Unit/Catalog/CategoryFieldValidatorTest.php` (`test_t_c_e2_06_05_making_a_field_required_applies_only_at_next_validation`), `tests/Integration/Catalog/CategoryFieldWritesTest.php` (`test_t_c_e2_06_06_field_and_option_changes_touch_no_value_rows`).

## POST /admin/category-fields/{field}/hide

Hide a field (the way a field is removed).

- Permission: `categories.manage`.
- Purpose: keep the field and its saved values and take it out of the form of its category and of every category below. Repeating the call changes and audits nothing. Audited as `category_field.hidden`.

Request: no body.

Response `200`: the field with `"is_hidden": true`.

| HTTP | Code | When |
| --- | --- | --- |
| 409 | `catalog.system_field` | The field is a system field (the main category's Images gallery). |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_06_01_removing_a_field_hides_it_and_keeps_the_row`, `test_hiding_a_system_field_is_refused_and_a_hidden_clash_cannot_be_shown`, `test_repeat_hide_and_show_write_one_audit_entry_and_clear_the_cache_once`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_05_main_category_gets_a_system_images_field_that_cannot_be_hidden`), `tests/Feature/Catalog/CategoryFormTest.php` (`test_t_c_e2_05_03_subcategory_can_add_but_not_hide_an_inherited_field`, `test_hiding_through_a_child_route_cannot_reach_the_parents_field`, `test_t_c_e2_05_04_field_hidden_on_a_parent_leaves_every_child_form`).

## POST /admin/category-fields/{field}/show

Show a hidden field.

- Permission: `categories.manage`.
- Purpose: put the field back in the forms. The label rule is checked again. Repeating the call changes and audits nothing. Audited as `category_field.shown`.

Request: no body.

Response `200`: the field with `"is_hidden": false`.

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `catalog.label_taken` | The Arabic label now clashes with a visible field above or below (another field took it, or a move created the clash). |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_06_01_removing_a_field_hides_it_and_keeps_the_row`, `test_hiding_a_system_field_is_refused_and_a_hidden_clash_cannot_be_shown`, `test_repeat_hide_and_show_write_one_audit_entry_and_clear_the_cache_once`), `tests/Feature/Catalog/CategoryMoveTest.php` (`test_a_hidden_field_cannot_be_shown_after_a_move_made_its_label_clash`).

## POST /admin/category-fields/{field}/options

Add an option to a choice field.

- Permission: `categories.manage`.
- Purpose: only single-choice and multiple-choice fields have options. The option goes last. Audited as `category_field_option.created`.

Request:

```json
{ "name": { "ar": "أحمر", "en": "Red" } }
```

Response `201`:

```json
{
  "success": true,
  "data": { "id": 31, "name": { "ar": "أحمر", "en": "Red" }, "position": 1, "is_hidden": false },
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | The field type has no options (`errors.field`), or `name` is malformed. |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages`, `test_t_c_e2_03_10_field_and_option_writes_are_audited`), `tests/Integration/Catalog/CategoryFormCacheTest.php` (`test_option_writes_show_in_the_cached_child_form_after_each_write`).

## PUT /admin/category-fields/{field}/options/reorder

Reorder a field's options.

- Permission: `categories.manage`.
- Purpose: `ids` must be exactly the field's option ids (hidden included). Audited as `category_field_option.reordered`.

Request:

```json
{ "ids": [33, 31, 32] }
```

Response `200`:

```json
{ "success": true, "data": null, "message": "تمت إعادة ترتيب الخيارات.", "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f" }
```

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.failed` | `ids` is not exactly the field's option ids (`errors.ids`). |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages`, `test_reorder_refuses_ids_that_belong_to_another_category_or_field`), `tests/Integration/Catalog/CategoryFormCacheTest.php` (`test_option_writes_show_in_the_cached_child_form_after_each_write`).

## PATCH /admin/category-field-options/{option}

Rename an option.

- Permission: `categories.manage`.
- Purpose: replace the Arabic and English names. Saved ad values hold option ids, so ads are not changed. Audited as `category_field_option.updated`.

Request:

```json
{ "name": { "ar": "أحمر غامق", "en": "Dark red" } }
```

Response `200`: the option (same shape as the add answer).

| HTTP | Code | When |
| --- | --- | --- |
| 422 | `validation.arabic_required` | `name.ar` missing or without Arabic letters. |

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages`, `test_t_c_e2_03_10_field_and_option_writes_are_audited`), `tests/Integration/Catalog/CategoryFormCacheTest.php` (`test_option_writes_show_in_the_cached_child_form_after_each_write`).

## POST /admin/category-field-options/{option}/hide

Hide an option.

- Permission: `categories.manage`.
- Purpose: keep the option (ads that chose it still show it) and take it out of the forms. Repeating the call changes and audits nothing. Audited as `category_field_option.hidden`.

Request: no body.

Response `200`: the option with `"is_hidden": true`.

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages`, `test_repeat_hide_and_show_write_one_audit_entry_and_clear_the_cache_once`), `tests/Feature/Catalog/CategoryFormTest.php` (`test_the_form_gives_visible_options_and_texts_in_the_request_language_with_arabic_fallback`).

## POST /admin/category-field-options/{option}/show

Show a hidden option.

- Permission: `categories.manage`.
- Purpose: put the option back in the forms. Audited as `category_field_option.shown`.

Request: no body.

Response `200`: the option with `"is_hidden": false`.

Errors: only the common ones.

Tests: `tests/Feature/Catalog/CategoryFieldsTest.php` (`test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages`, `test_repeat_hide_and_show_write_one_audit_entry_and_clear_the_cache_once`).

## GET /categories

List categories (public).

- Permission: public, no token.
- Purpose: the visible tree for the app. A hidden category leaves together with everything under it. `name` is plain text in the request language (Arabic when English is missing). `can_hold_ads` is true only for a leaf subcategory (the new-ad flow offers only those).
- Request: no body. Header `Accept-Language: ar` or `en`.

Response `200`:

```json
{
  "success": true,
  "data": [
    {
      "id": 3,
      "parent_id": null,
      "name": "إلكترونيات",
      "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
      "position": 1,
      "can_hold_ads": false,
      "depth": 1,
      "children": [
        {
          "id": 12,
          "parent_id": 3,
          "name": "هواتف ذكية",
          "image_url": "https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp",
          "position": 1,
          "can_hold_ads": true,
          "depth": 2,
          "children": []
        }
      ]
    }
  ],
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Errors: only `429 http.too_many_requests`.

Tests: `tests/Feature/Catalog/CategoriesEndpointTest.php` (`test_t_c_e2_01_04_public_tree_returns_names_in_request_language_with_fallback`), `tests/Feature/Catalog/CategoryHideRemoveTest.php` (`test_t_c_e2_01_07_hidden_category_and_its_subtree_leave_the_public_tree`, `test_t_c_e2_01_12_only_leaf_subcategories_can_hold_ads`), `tests/Acceptance/Catalog/CategoryFormTest.php` (`test_t_c_e2_01_14_admin_builds_a_three_level_tree_and_the_public_sees_it`).

## GET /categories/{category}/form

Get a category's form schema (public).

- Permission: public, no token.
- Purpose: the merged form for posting or editing an ad: visible fields of the ancestors from the top down, then the category's own. A field hidden on any level, system fields and hidden options are left out. `label`, `placeholder` and option `name` follow `Accept-Language` (Arabic when missing). `inherited` marks ancestor fields. `gallery` is the main category's system Images field with limits resolved against the settings (`null` when it has none). Answers for hidden categories too (so ads already there can be edited); `category.can_hold_ads` is false for hidden categories, main categories and categories with subcategories.
- Request: no body.

Response `200` (`Accept-Language: ar`):

```json
{
  "success": true,
  "data": {
    "category": { "id": 12, "name": "هواتف ذكية", "can_hold_ads": true },
    "fields": [
      {
        "id": 2,
        "field_type": "single_choice",
        "label": "الحالة",
        "placeholder": null,
        "is_required": true,
        "is_filterable": true,
        "inherited": true,
        "options": [
          { "id": 4, "name": "جديد" },
          { "id": 5, "name": "مستعمل" }
        ]
      },
      {
        "id": 7,
        "field_type": "number",
        "label": "سنة الصنع",
        "placeholder": "مثال: 2020",
        "is_required": true,
        "is_filterable": true,
        "inherited": false,
        "settings": { "min": 1990, "max": 2026, "decimals": 0 }
      }
    ],
    "gallery": {
      "field_id": 1,
      "label": "الصور",
      "is_required": false,
      "limits": { "max_files": 10, "max_size_mb": 5, "formats": ["jpg", "png", "webp"] }
    }
  },
  "request_id": "9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f"
}
```

Images and video fields also carry `limits` (video adds `mode` and `link_hosts`).

| HTTP | Code | When |
| --- | --- | --- |
| 404 | `http.not_found` | The category id does not exist. |

Tests: `tests/Feature/Catalog/CategoryFormTest.php` (`test_t_c_e2_05_01_form_lists_ancestor_fields_top_down_then_own`, `test_t_c_e2_05_04_field_hidden_on_a_parent_leaves_every_child_form`, `test_t_c_e2_05_06_hidden_category_form_answers_with_can_hold_ads_false`, `test_a_public_caller_reading_a_hidden_category_form_gets_the_minimal_shape`, `test_t_c_e2_05_08_fields_of_old_ancestors_leave_the_form_after_a_move`, `test_the_form_gives_visible_options_and_texts_in_the_request_language_with_arabic_fallback`, `test_a_field_with_an_unknown_stored_type_is_skipped_and_reported_not_a_500`), `tests/Feature/Catalog/GalleryFieldsTest.php` (`test_t_c_e2_04_06_every_level_shows_the_main_category_gallery_config`), `tests/Acceptance/Catalog/CategoryFormTest.php` (`test_t_c_e2_03_11_admin_builds_a_form_and_the_public_form_shows_it_in_order`, `test_t_c_e2_05_07_three_level_inheritance_end_to_end`).

---

## Documentation guard tests

- `tests/System/ApiDocumentationTest.php`: every Catalog and Locations route (and `PUT /me/area`) has a summary, a tag, a permission line, a covering-tests line, exactly one success response with an example and no `204`; write routes have a request body and every path parameter is documented; the business-rule error codes appear in the error responses.
- `tests/System/Epic2ApiExamplesTest.php`: the response examples keep the keys of the real responses.
