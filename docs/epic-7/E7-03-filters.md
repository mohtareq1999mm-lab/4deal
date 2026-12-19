# E7-03 Filters

ClickUp: [E7-03 Filters](https://app.clickup.com/t/123nktk118p) (pulled 2026-12-20). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-8. Decision status: Confirmed.

GitHub: not created yet.

User story: As a visitor, I want to filter results, so that I can narrow them down.

## Acceptance criteria (word for word)

1. Filters exist for category, location and every field the Admin marked as filterable.
2. Number fields filter by range, choice fields by option, yes or no fields by value.
3. Filters combine.
4. An ad with no value for a filter field does not match that filter.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-03-BE | [123nktk11eu](https://app.clickup.com/t/123nktk11eu) | Filter definitions from the category fields, filtered queries |
| E7-03-FE | [123nktk11ev](https://app.clickup.com/t/123nktk11ev) | Filter panel built from the category's fields |
| E7-03-UI | [123nktk11ew](https://app.clickup.com/t/123nktk11ew) | Filter panel design |
| E7-03-TEST | [123nktk11ex](https://app.clickup.com/t/123nktk11ex) | Each field type filters correctly; combined filters; ads added before a new field existed |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-03-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D7, D14, D20 in [PLAN.md](PLAN.md).

1. `category` includes every leaf under it; `area` takes an area or a governorate (a governorate includes its areas).
2. Field filters `filters[<field id>]` need `category` and count only fields marked filterable for it (own or inherited). Number and date: `min` and `max`. Single choice: one or more option ids. Multi choice: any of the chosen options. Yes or no: the value. Number inputs accept Arabic digits (D20).
3. All filters combine with the keyword and with each other.
4. An ad with no value for a filtered field does not match.
5. 422 for a hidden field or option, a field that is not filterable or not in the category, and a hidden category or area (D14).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-03-01 | 1 | Feature | `test_TC_E7_03_01_category_filter_includes_every_leaf_below_it` |
| TC-E7-03-02 | 1 | Feature | `test_TC_E7_03_02_governorate_filter_includes_its_areas` |
| TC-E7-03-03 | 2 | Feature | `test_TC_E7_03_03_number_and_date_fields_filter_by_range_with_arabic_digits` |
| TC-E7-03-04 | 2 | Feature | `test_TC_E7_03_04_single_and_multi_choice_fields_filter_by_option` |
| TC-E7-03-05 | 2 | Feature | `test_TC_E7_03_05_yes_or_no_fields_filter_by_value` |
| TC-E7-03-06 | 3 | Feature | `test_TC_E7_03_06_filters_combine_with_each_other_and_the_keyword` |
| TC-E7-03-07 | 4 | Feature | `test_TC_E7_03_07_ad_without_a_value_does_not_match_including_ads_added_before_the_field_existed` |
| TC-E7-03-08 | 5 | Feature | `test_TC_E7_03_08_hidden_or_unfilterable_fields_and_hidden_category_or_area_answer_422` |

TC-E2-07-10 (filter ads by location) from Epic 2 is covered by TC-E7-03-02.
