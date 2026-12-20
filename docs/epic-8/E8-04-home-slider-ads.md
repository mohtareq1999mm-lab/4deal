# E8-04 Home slider ads

ClickUp: [E8-04 Home slider ads](https://app.clickup.com/t/123nktk118y) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-9. Decision status: Confirmed.

User story: As an Admin, I want to choose which paid ads appear in the home slider and for how long, so that the slider shows the right ads.

## Acceptance criteria (word for word)

1. Each package sets how many of its ads may be on the home page.
2. The Admin sees only eligible ads: live paid ads whose package allows the home page and still has room.
3. Each placement has a start and an end, to the hour.
4. A placement ends when its subscription ends, even if its end time is later.
5. The Admin orders the slider ads by drag and drop; the default order is newest first.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-04-BE | [123nktk11fn](https://app.clickup.com/t/123nktk11fn) | Eligible ads list, placements with start and end, package count check |
| E8-04-FE | [123nktk11fp](https://app.clickup.com/t/123nktk11fp) | Placement screen; slider on the home page |
| E8-04-UI | [123nktk11fq](https://app.clickup.com/t/123nktk11fq) | Slider design |
| E8-04-TEST | [123nktk11fr](https://app.clickup.com/t/123nktk11fr) | Over-count is refused; the placement disappears when the subscription ends |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-04-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D8, D9, D17, D20, D22 in [PLAN.md](PLAN.md).

1. The package's `home_page_slots` caps the owner's nominations (the Epic 4 switch, unchanged).
2. With `placements.manage`, the Admin sees only nominated, eligible ads: live, visible paid ads whose package allows the home page.
3. The Admin places an ad with a start and an end, to the hour, Cairo time. An ad has at most one active home placement (D17).
4. A paid placement ends when its subscription ends, even if its end time is later. A placement shows only while its ad is live and visible; its time keeps running while the ad is paused.
5. Default order newest first; the Admin reorders.
6. The owner's ad response shows `home_page_status`: `not_nominated`, `nominated` or `placed`. Turning the switch off ends an active placement at once, with an audit entry.
7. Every placement create, change and end writes an audit entry.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-04-01 | 1 | Feature | `test_TC_E8_04_01_nomination_over_the_package_number_is_refused` |
| TC-E8-04-02 | 2 | Feature | `test_TC_E8_04_02_eligible_list_has_only_nominated_live_paid_ads` |
| TC-E8-04-03 | 3 | Feature | `test_TC_E8_04_03_placement_with_start_and_end_to_the_hour` |
| TC-E8-04-04 | 3 | Feature | `test_TC_E8_04_04_second_active_placement_for_an_ad_is_refused` |
| TC-E8-04-05 | 4 | Feature | `test_TC_E8_04_05_placement_disappears_when_the_subscription_ends` |
| TC-E8-04-06 | 4 | Feature | `test_TC_E8_04_06_paused_ad_is_not_shown_and_its_time_keeps_running` |
| TC-E8-04-07 | 5 | Feature | `test_TC_E8_04_07_slider_is_newest_first_until_reordered` |
| TC-E8-04-08 | 6 | Feature | `test_TC_E8_04_08_owner_sees_nomination_status` |
| TC-E8-04-09 | 6 | Feature | `test_TC_E8_04_09_turning_the_switch_off_ends_the_placement` |
| TC-E8-04-10 | 7 | Feature | `test_TC_E8_04_10_placement_changes_are_audited` |
