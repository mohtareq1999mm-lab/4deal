# E4-02 Package rights

ClickUp: [E4-02 Package rights](https://app.clickup.com/t/123nktk1181) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want to choose what each package allows, so that packages differ in value.

## Acceptance criteria (word for word)

1. Rights per package: how many of its ads may appear on the home page, showing at the top of a category, showing in related ads, and which restricted categories it unlocks.
2. Top of category has no limit per package.
3. Rights only under an active subscription; home page limit; media limit order.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-02-BE | [123nktk11cn](https://app.clickup.com/t/123nktk11cn) | Rights and media limits per package; home page switch per ad |
| E4-02-FE | [123nktk11cp](https://app.clickup.com/t/123nktk11cp) | Rights screen in package management |
| E4-02-TEST | [123nktk11cq](https://app.clickup.com/t/123nktk11cq) | Rights only under an active subscription; home page limit; media limit order |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-02-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D3, D21, D22 in [PLAN.md](PLAN.md).

- Home page: the owner switches "Show on home page" per paid ad, up to the package's number per subscription, only while the ad is live and the subscription active. Off frees the place at once; a stopped ad frees it automatically.
- Top of category and related ads: yes or no per package; top of category covers every live ad of the subscription.
- Unlocks: a list of restricted category ids, each covering its subtree.
- Media limits: `max_images_per_ad` and `max_videos_per_ad` per package, optionally per ad number. Precedence for a paid ad: ad number limit, package default, category field, settings. Count only; size from category or settings.
- All rights and limits are copied into the subscription at grant. Epic 4 stores and exposes them; Epic 7 does the placement.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-02-01 | 1 | Feature | `test_TC_E4_02_01_owner_switches_home_page_on_up_to_the_package_number` |
| TC-E4-02-02 | 1 | Feature | `test_TC_E4_02_02_home_page_switch_is_refused_on_a_non_live_ad_or_ended_subscription` |
| TC-E4-02-03 | 1 | Integration | `test_TC_E4_02_03_stopped_ad_frees_its_home_page_place` |
| TC-E4-02-04 | 2 | Feature | `test_TC_E4_02_04_ad_response_exposes_top_of_category_and_related_ads_rights` |
| TC-E4-02-05 | 3 | Feature | `test_TC_E4_02_05_unlocked_category_covers_its_subtree` |
| TC-E4-02-06 | 4 | Integration | `test_TC_E4_02_06_ad_number_limit_wins_over_package_default` |
| TC-E4-02-07 | 4 | Integration | `test_TC_E4_02_07_package_default_wins_over_category_field_and_settings` |
| TC-E4-02-08 | 4 | Integration | `test_TC_E4_02_08_free_ad_keeps_category_then_settings_limits` |
| TC-E4-02-09 | 4 | Feature | `test_TC_E4_02_09_size_limit_still_comes_from_category_or_settings` |
| TC-E4-02-10 | 5 | Feature | `test_TC_E4_02_10_rights_and_limits_are_copied_at_grant` |
