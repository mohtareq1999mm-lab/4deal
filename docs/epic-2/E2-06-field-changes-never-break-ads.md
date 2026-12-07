# E2-06 Field changes never break ads

ClickUp: [E2-06 Field changes never break ads](https://app.clickup.com/t/123nktk117m) (read 2026-12-06). Stage: S8 (rules on fields in S5). Decisions: D16, D17, D25, D26, ADR 0011.

User story: As an Admin, I want to change a category's fields freely, so that I do not have to touch existing ads.

## Acceptance criteria (word for word)

1. Saved values stay in place.
2. A removed field is hidden, not deleted.
3. Published ads stay live.
4. At the owner's next edit, new required fields must be filled in.

## What Epic 2 builds

Ads do not exist yet (Epic 3). Epic 2 builds the field-side rules and the validator, and tests them with fake value arrays keyed by category field id:

- Fields and options are hidden (`hidden_at`), never deleted while their category exists (S5). Type is locked.
- Values are keyed by category field id (ADR 0011), so a rename never touches them.
- `CategoryFieldValidator::rules(Category $category): array` returns rules for `values.{field_id}` for every visible field of the merged form. Values for hidden or no-longer-inherited fields are ignored (kept, not validated, not shown).
- `CategoryFieldValidator::missingRequired(Category $category, array $values): list<int>` returns the ids of visible required fields with no value. Epic 3 calls it on the owner's next edit and refuses the save until they are filled. Nothing runs against live ads when a field changes, so published ads stay live.
- The same applies after a category move (D7): values of fields no longer inherited are kept, not validated and not shown; fields newly inherited and required are returned by `missingRequired` at the next edit.
- `CategoryFieldValidator::galleryRules(Category $category)` returns the gallery limits of the category's main category (E2-04); a gallery over them after a move or a settings change is refused at the next edit, and its images are kept until then.
- Editing an existing ad uses `CategoryPostingRules::assertCanKeepAd` (hidden category allowed), not `assertCanReceiveNewAd` (D25).

## What Epic 3 builds

The `ad_field_values` table, the ad gallery, saving values, the edit flow that calls `assertCanKeepAd`, `missingRequired` and `galleryRules`, and the E2-06 tests on real live ads (TC-E2-06-07, 08 and 12, and TC-E2-06-06 re-run on the real table). Plan D33.

## Frontend contract

On the ad edit screen (Epic 3), the frontend reads the form schema (E2-05) and highlights required fields with no saved value. The edit endpoint (Epic 3) answers 422 `validation.failed` with `errors.values.{field_id}` for each missing one.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-06-01 | 2 | Feature | `test_TC_E2_06_01_removing_a_field_hides_it_and_keeps_the_row` |
| TC-E2-06-02 | 1 | Unit | `test_TC_E2_06_02_values_keyed_by_field_id_survive_a_rename` |
| TC-E2-06-03 | 1 | Unit | `test_TC_E2_06_03_values_of_hidden_fields_are_ignored_not_refused` |
| TC-E2-06-04 | 4 | Unit | `test_TC_E2_06_04_missing_required_lists_new_required_fields` |
| TC-E2-06-05 | 4 | Unit | `test_TC_E2_06_05_making_a_field_required_applies_only_at_next_validation` |
| TC-E2-06-06 | 3 | Integration | `test_TC_E2_06_06_field_changes_touch_no_value_rows` (fake values table in the test) |
| TC-E2-06-07 | 1, 3 | Epic 3 | Add, remove and rename a field while ads are live |
| TC-E2-06-08 | 4 | Epic 3 | Owner is asked for new required fields at the next edit |
| TC-E2-06-09 | 1 | Unit | `test_TC_E2_06_09_values_of_fields_no_longer_inherited_after_a_move_are_kept_and_ignored` |
| TC-E2-06-10 | 4 | Unit | `test_TC_E2_06_10_newly_inherited_required_fields_are_missing_after_a_move` |
| TC-E2-06-11 | 3 | Unit | `test_TC_E2_06_11_editing_an_ad_in_a_hidden_category_passes_the_keep_check` |
| TC-E2-06-12 | 1, 4 | Epic 3 | After a category move, an ad keeps its old values (hidden), stays live, and the owner fills new required fields at the next edit (E3-04, E3-07) |
