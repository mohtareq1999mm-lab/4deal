# E4-03 Restricted categories

ClickUp: [E4-03 Restricted categories](https://app.clickup.com/t/123nktk1182) (pulled 2026-12-15). Priority: P1. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want some categories open only to subscribers, so that packages are worth paying for.

## Acceptance criteria (word for word)

1. The Admin decides which categories are restricted, when creating or editing a category.
2. Free users cannot post in it; a package that unlocks it lets its ads be posted there.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-03-BE | [123nktk11cr](https://app.clickup.com/t/123nktk11cr) | Restricted flag and the posting check |
| E4-03-FE | [123nktk11ct](https://app.clickup.com/t/123nktk11ct) | Lock message when a free user picks a restricted category |
| E4-03-TEST | [123nktk11cu](https://app.clickup.com/t/123nktk11cu) | Free user is refused by the API; a package that unlocks it can post |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-03-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D5, D10, D30 in [PLAN.md](PLAN.md).

- `restricted` is a flag on any category and covers its subtree; set in the category create and edit screens.
- A package unlocks a category by id, covering its subtree.
- The check runs for new ads, replacements, moves into a package, returns after a renewal and the free resubmit of a paid ad. It never runs for a free renew or a normal resubmit of an ad already in the category. Refusal: 422 `catalog.category_not_postable`.
- Existing ads stay live. An Admin move may put an ad into a restricted category without a subscription.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-03-01 | 1 | Feature | `test_TC_E4_03_01_admin_sets_restricted_on_category_create_and_edit` |
| TC-E4-03-02 | 1 | Feature | `test_TC_E4_03_02_free_ad_under_a_restricted_parent_is_refused_with_422` |
| TC-E4-03-03 | 2 | Feature | `test_TC_E4_03_03_subscription_that_unlocks_the_category_can_post` |
| TC-E4-03-04 | 3 | Feature | `test_TC_E4_03_04_replacement_and_move_into_a_package_are_checked` |
| TC-E4-03-05 | 3 | Feature | `test_TC_E4_03_05_free_renew_and_normal_resubmit_are_not_checked` |
| TC-E4-03-06 | 4 | Feature | `test_TC_E4_03_06_existing_ads_stay_live_after_the_category_becomes_restricted` |
| TC-E4-03-07 | 4 | Feature | `test_TC_E4_03_07_admin_moves_an_ad_into_a_restricted_category` |
