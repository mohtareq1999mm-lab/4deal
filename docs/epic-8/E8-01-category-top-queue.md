# E8-01 Category-top queue

ClickUp: [E8-01 Category-top queue](https://app.clickup.com/t/123nktk118v) (pulled 2026-12-20). Priority: P1. Teams: BE. Sprint: sprint-8. Decision status: Confirmed.

User story: As an advertiser with a package, I want my ad to get its turn at the top of its category, so that more buyers see it.

## Acceptance criteria (word for word)

1. Paid ads whose package allows top of category enter a queue for their category.
2. Each ad holds the first place for the number of hours the Admin set, then moves to the end of the queue, and the next ad takes the first place.
3. A new paid ad enters first among the automatic ads, right after the ads the Admin arranged.
4. There is no limit on how many of a user's ads enter the queue.
5. When a subscription ends, its ads leave the queue.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-01-BE | [123nktk11fb](https://app.clickup.com/t/123nktk11fb) | Queue per category, scheduled rotation, entry rule |
| E8-01-TEST | [123nktk11fc](https://app.clickup.com/t/123nktk11fc) | Rotation after the set hours, position of a new ad, leaving at subscription end, job run ... |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-01-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D1, D2, D3, D4, D7, D16 in [PLAN.md](PLAN.md).

1. An ad is in its leaf category's queue only while it is live, visible and under an active subscription whose package allows top of category. Paused, suspended, hidden or stopped ads leave the queue (D1).
2. Only an ad's first entry ever takes first place: it starts a full turn at once, and the displaced ad becomes second with its turn restarting when it is first again (D2, D16). An ad that returns after a pause, hide or suspension, is moved by the Admin to another leaf, returns through a new subscription, or is a replacement, enters at the end. A free ad moved into a package takes first place (its first entry).
3. A job every 5 minutes moves the first ad to the end once its turn has run `top_of_category_hours` and reindexes the category's queue ads; the search document carries `placement_rank` (0 pinned, 1 queue, 2 free) and `placement_order` (D3). A change of the setting applies from the next turn (D4).
4. No limit on how many of a user's ads are in the queue.
5. The order applies only on the leaf category's own page; a parent category page is newest first and keyword search is by relevance (D7).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-01-01 | 1 | Feature | `test_TC_E8_01_01_only_live_paid_ads_with_the_right_enter_the_queue` |
| TC-E8-01-02 | 1 | Feature | `test_TC_E8_01_02_paused_suspended_hidden_or_stopped_ads_leave_the_queue` |
| TC-E8-01-03 | 2 | Feature | `test_TC_E8_01_03_first_entry_takes_first_place_and_displaced_ad_is_second` |
| TC-E8-01-04 | 2 | Feature | `test_TC_E8_01_04_returning_ad_enters_at_the_end` |
| TC-E8-01-05 | 2 | Feature | `test_TC_E8_01_05_free_ad_moved_into_a_package_takes_first_place_once` |
| TC-E8-01-06 | 2 | Feature | `test_TC_E8_01_06_ad_moved_to_another_leaf_or_replacement_enters_at_the_end` |
| TC-E8-01-07 | 3 | Feature | `test_TC_E8_01_07_rotation_job_moves_the_first_ad_after_its_hours` |
| TC-E8-01-08 | 3 | Feature | `test_TC_E8_01_08_changed_turn_length_applies_from_the_next_turn` |
| TC-E8-01-09 | 4 | Feature | `test_TC_E8_01_09_many_ads_of_one_user_all_enter_the_queue` |
| TC-E8-01-10 | 5 | Feature | `test_TC_E8_01_10_parent_category_page_is_newest_first_and_search_ignores_the_queue` |
| TC-E8-01-11 | 1 | Feature | `test_TC_E8_01_11_ending_subscription_removes_its_ads_from_the_queue` |
| TC-E8-01-12 | 2 | Feature | `test_TC_E8_01_12_ad_returning_after_a_suspension_enters_at_the_end` |
| TC-E8-01-13 | 2 | Feature | `test_TC_E8_01_13_ad_returning_after_its_category_is_hidden_then_shown_enters_at_the_end` |
| TC-E8-01-14 | 2 | Feature | `test_TC_E8_01_14_stopped_ad_returned_by_a_new_subscription_enters_at_the_end` |
| TC-E8-01-15 | 2 | Feature | `test_TC_E8_01_15_moved_paused_ad_gets_its_first_entry_when_the_owner_resumes_it` |
| TC-E8-01-16 | 1 | Feature | `test_TC_E8_01_16_ad_whose_subscription_has_ended_is_not_queued_and_the_job_drops_it` |
