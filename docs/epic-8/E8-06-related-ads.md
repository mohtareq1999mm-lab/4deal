# E8-06 Related ads

ClickUp: [E8-06 Related ads](https://app.clickup.com/t/123nktk1190) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-9. Decision status: Confirmed.

User story: As an advertiser with a package, I want my ads to appear as related ads on similar ads' pages, so that I get more views.

## Acceptance criteria (word for word)

1. An ad page shows related ads from the same category.
2. Only ads whose package allows related ads appear, and only while the subscription is active.
3. The ad being viewed never appears in its own related list.
4. Each section shows 6 related ads, cached per category, and the selection changes every 10 minutes.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-06-BE | [123nktk11fw](https://app.clickup.com/t/123nktk11fw) | Related ads selection |
| E8-06-FE | [123nktk11fx](https://app.clickup.com/t/123nktk11fx) | Related ads section on the ad page |
| E8-06-UI | [123nktk11fy](https://app.clickup.com/t/123nktk11fy) | Section design |
| E8-06-TEST | [123nktk11fz](https://app.clickup.com/t/123nktk11fz) | Package without the right never appears; ended subscription disappears |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-06-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D11 in [PLAN.md](PLAN.md).

1. `related_ads` on `GET /api/v1/ads/{ad}` holds ads from the same leaf category only, as ad cards; no parent fallback.
2. Eligible: live, visible ads under an active subscription whose package has `related_ads`. Free ads never fill the gap.
3. The viewed ad never appears in its own list.
4. Every 10 minutes the cache for each category picks 7 at random; the viewed ad is dropped and up to 6 are shown.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-06-01 | 1 | Feature | `test_TC_E8_06_01_related_ads_come_from_the_same_leaf_only` |
| TC-E8-06-02 | 2 | Feature | `test_TC_E8_06_02_package_without_the_right_never_appears` |
| TC-E8-06-03 | 2 | Feature | `test_TC_E8_06_03_ended_subscription_disappears` |
| TC-E8-06-04 | 2 | Feature | `test_TC_E8_06_04_free_ads_never_fill_the_gap` |
| TC-E8-06-05 | 3 | Feature | `test_TC_E8_06_05_viewed_ad_is_not_in_its_own_list` |
| TC-E8-06-06 | 4 | Feature | `test_TC_E8_06_06_at_most_6_and_the_pick_is_cached_for_10_minutes` |
