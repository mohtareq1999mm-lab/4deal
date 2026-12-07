# E2-03 Add a field to a category

ClickUp: [E2-03 Add a field to a category](https://app.clickup.com/t/123nktk117h) (read 2026-12-06). Stage: S5. Decisions: D15 to D21.

User story: As an Admin, I want to pick a type and attach it to a category, so that the ad form asks the right questions.

## Acceptance criteria (word for word)

1. The Admin picks a type and sets the label (Arabic required, English optional), placeholder, required or optional, filterable or not, and order.
2. Choice fields have their own options per category, each with Arabic and English names.
3. The same type can be used in many categories with different labels.
4. The ad form shows the fields in the set order.

## Endpoints (guard `admin`, permission `categories.manage`)

| Method and path | Body | Result |
|---|---|---|
| `GET /api/v1/admin/categories/{category}/fields` | | Full form: inherited fields (with `inherited_from`) then own, hidden ones included |
| `POST /api/v1/admin/categories/{category}/fields` | `field_type` (key), `label[ar]`, `label[en]`, `placeholder[ar]`, `placeholder[en]`, `is_required`, `is_filterable`, `settings` | 201, the field |
| `PATCH /api/v1/admin/category-fields/{field}` | same without `field_type` | The field |
| `PUT /api/v1/admin/categories/{category}/fields/reorder` | `ids` (all own field ids, new order) | 204 |
| `POST /api/v1/admin/category-fields/{field}/hide` and `/show` | | The field |
| `POST /api/v1/admin/category-fields/{field}/options` | `name[ar]`, `name[en]` | 201, the option |
| `PATCH /api/v1/admin/category-field-options/{option}` | `name[ar]`, `name[en]` | The option |
| `PUT /api/v1/admin/category-fields/{field}/options/reorder` | `ids` | 204 |
| `POST /api/v1/admin/category-field-options/{option}/hide` and `/show` | | The option |

Rules:
- `field_type` in a PATCH: 422 `validation.failed` (type is locked, D16).
- `is_filterable` on a type that cannot filter: 422 `catalog.field_not_filterable`.
- Arabic label already used by a visible field in the category's ancestors, the category itself or any category below it: 422 `catalog.label_taken`. System Images fields are not compared (E2-04). The same check runs on a category move (E2-01).
- `settings` keys not accepted by the type, or `min` > `max`: 422 `validation.failed`.
- Options on a non-choice field: 422 `validation.failed`. A choice field needs at least one visible option before it appears in the public form.
- Hiding the system Images field: 409 `catalog.system_field`.
- Every write is audited and clears the tree cache.

## Frontend contract

Field (admin):

```json
{
  "id": 41,
  "category_id": 3,
  "field_type": "single_choice",
  "label": {"ar": "عدد الغرف", "en": "Rooms"},
  "placeholder": {"ar": "اختر", "en": null},
  "is_required": true,
  "is_filterable": true,
  "is_system": false,
  "is_active": true,
  "is_hidden": false,
  "position": 1,
  "settings": {},
  "inherited_from": null,
  "options": [
    {"id": 7, "name": {"ar": "غرفة", "en": "1 room"}, "position": 0, "is_hidden": false}
  ]
}
```

`is_active` is false only for a system Images field whose category is no longer a main category (E2-04); show it greyed as "not used". `inherited_from` is the id of the ancestor category that owns the field, or `null` for the category's own field. Inherited fields are read-only in this category's screen; the frontend links to the owning category to edit them.

## UI notes

- Field builder screen per category: inherited fields first (locked, with "inherited from X"), then own fields with drag to reorder.
- Add field: pick a type from `GET field-types`, then label, placeholder, required switch, filterable switch (disabled when the type cannot filter), type settings.
- Choice fields: option list with add, rename, drag to reorder, hide.
- The type select is disabled when editing an existing field.

## Error codes (new)

`catalog.field_not_filterable` (422), `catalog.label_taken` (422), `catalog.system_field` (409).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-03-01 | 1 | Feature | `test_TC_E2_03_01_admin_adds_a_field_with_label_placeholder_flags_and_order` |
| TC-E2-03-02 | 1 | Feature | `test_TC_E2_03_02_arabic_label_is_required_english_optional` |
| TC-E2-03-03 | 1 | Feature | `test_TC_E2_03_03_only_number_choice_and_yes_no_can_be_filterable` |
| TC-E2-03-04 | 2 | Feature | `test_TC_E2_03_04_choice_field_has_its_own_options_in_two_languages` |
| TC-E2-03-05 | 3 | Feature | `test_TC_E2_03_05_same_type_in_two_categories_with_different_labels` |
| TC-E2-03-06 | 3 | Feature | `test_TC_E2_03_06_duplicate_arabic_label_in_one_form_is_refused` |
| TC-E2-03-07 | 4 | Feature | `test_TC_E2_03_07_form_follows_the_set_order_after_reorder` |
| TC-E2-03-08 | 1 | Feature | `test_TC_E2_03_08_field_type_cannot_be_changed` |
| TC-E2-03-09 | 1 | Feature | `test_TC_E2_03_09_settings_are_checked_per_type` |
| TC-E2-03-10 | all | Feature | `test_TC_E2_03_10_field_and_option_writes_are_audited` |
| TC-E2-03-11 | all | Acceptance | `test_TC_E2_03_11_admin_builds_a_form_and_the_public_form_shows_it_in_order` |
