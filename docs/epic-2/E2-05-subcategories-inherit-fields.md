# E2-05 Subcategories inherit fields

ClickUp: [E2-05 Subcategories inherit fields](https://app.clickup.com/t/123nktk117k) (read 2026-12-06). Stage: S6. Decision: D22.

User story: As an Admin, I want subcategories to reuse their parent's fields, so that I do not repeat the setup.

## Acceptance criteria (word for word)

1. A subcategory shows its parent's fields first, then its own.
2. A change to a parent field applies to its subcategories.
3. A subcategory can add fields but cannot remove inherited ones.

## Design

- With any depth, "parent's fields" means the fields of every ancestor: the main category's fields first, then each level down, then the category's own. Inside each level, by `position`.
- Fields are never copied. The form is built from the cached tree each time, so a change to an ancestor field shows in every category below at once.
- Field endpoints act on a field's own category. There is no endpoint to remove, hide or override an inherited field from a subcategory.
- A field hidden on an ancestor is hidden in every category below it.
- After a move, the inherited set of the whole moved subtree follows the new ancestors (D7). Fields no longer inherited leave the form; their saved values stay (E2-06). New inherited required fields are asked at the next edit.
- The gallery comes from the main category's system Images field (E2-04), not from field inheritance.
- The form endpoint answers for hidden categories too, so existing ads there can be edited. It returns `can_hold_ads: false` for them; the new-ad flow must not offer them.

## Endpoints

| Method and path | Result |
|---|---|
| `GET /api/v1/categories/{category}/form` | Form schema: gallery, visible merged fields with options and resolved limits, in order. Answers for hidden categories too, with `can_hold_ads: false`. 404 only for an unknown id. |
| `GET /api/v1/admin/categories/{category}/fields` | Admin view (E2-03), hidden ones included, with `inherited_from`. |

## Frontend contract

```json
{
  "category": {"id": 12, "name": "شقق للبيع", "can_hold_ads": true},
  "gallery": {"field_id": 5, "label": "الصور", "is_required": false,
    "limits": {"max_files": 10, "max_size_mb": 5, "formats": ["jpg", "png", "webp"]}},
  "fields": [
    {"id": 41, "field_type": "single_choice", "label": "عدد الغرف", "placeholder": "اختر", "is_required": true,
     "is_filterable": true, "inherited": true, "options": [{"id": 7, "name": "غرفة"}]},
    {"id": 58, "field_type": "number", "label": "المساحة (م²)", "is_required": true, "is_filterable": true,
     "inherited": false, "settings": {"min": 10, "max": 10000, "decimals": 0}}
  ]
}
```

Labels, placeholders and option names come in the request language with Arabic fallback. The ad form renders the gallery first, then `fields` in the given order.

## UI notes

The ad form shows merged fields with no visual split (users do not need to know which level a field comes from). The admin field builder shows inherited fields locked (E2-03).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-05-01 | 1 | Feature | `test_TC_E2_05_01_form_lists_ancestor_fields_top_down_then_own` |
| TC-E2-05-02 | 2 | Feature | `test_TC_E2_05_02_a_parent_field_change_reaches_every_level_below` |
| TC-E2-05-03 | 3 | Feature | `test_TC_E2_05_03_subcategory_can_add_but_not_hide_an_inherited_field` |
| TC-E2-05-04 | 2 | Feature | `test_TC_E2_05_04_field_hidden_on_a_parent_leaves_every_child_form` |
| TC-E2-05-05 | 1 | Feature | `test_TC_E2_05_05_moved_subtree_gets_the_new_ancestors_fields_at_every_level` |
| TC-E2-05-06 | 1 | Feature | `test_TC_E2_05_06_hidden_category_form_answers_with_can_hold_ads_false` |
| TC-E2-05-07 | all | Acceptance | `test_TC_E2_05_07_three_level_inheritance_end_to_end` |
| TC-E2-05-08 | 1 | Feature | `test_TC_E2_05_08_fields_of_old_ancestors_leave_the_form_after_a_move` |
