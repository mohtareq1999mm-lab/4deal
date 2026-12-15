# E4-09 Move and return paid ads

ClickUp: [E4-09 Move and return paid ads](https://app.clickup.com/t/123nktk2w0p) (created 2026-12-15). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-5. Decision status: Confirmed.

User story: As an advertiser, I want to keep my paid ads when a subscription ends, so that I do not lose them.

## Criteria as decided 2026-12-15

Decisions: D6, D11, D12, D13, D15, D18, D19, D29, D31 in [PLAN.md](PLAN.md).

1. When a subscription ends, its published ads become `expired` and its pending ads wait outside the review queue. The owner is notified and has 7 days; on day 5 a reminder says the ads are deleted in 2 days; after day 7 they are soft-deleted and purged a month later.
2. The owner may move an ended subscription's ads into another of their subscriptions that is approved or active and has room. They continue normally and count against that package.
3. Any new subscription (purchase or gift) granted during a grace period brings back all stopped ads from every ended subscription, oldest first. A return is a publication with no review; the ads run until the new subscription ends. The notification says how many ads came back and how many places are left.
4. A returning pending ad takes a place and goes back into the review queue at its original submission time.
5. An ad that fails the checks (category not unlocked, media over the limits, missing required fields) stays stopped with a `needs_edit` list, takes no place and keeps its own 7-day clock.
6. If the stopped ads do not fit, the owner has 2 days to choose. Warnings go out when the window opens, after 24 hours and 6 hours before it closes. If nothing is chosen, the oldest that fit are kept and the newest beyond the count are soft-deleted. No ad is deleted while the window is open.
7. A rejected paid ad is resubmitted to its own subscription. If that subscription is ended or full, the owner may resubmit it as a free ad with `as_free: true`, following all free rules. The owner ad response shows `free_resubmit` so the UI can warn first.

## Sub-tasks

| Id | Work |
|---|---|
| [E4-09-BE](https://app.clickup.com/t/123nktk2w13) | Grace period, returns after renewal, moves between subscriptions, choice window, free resubmit |
| [E4-09-FE](https://app.clickup.com/t/123nktk2w14) | Stopped ads list, move and choose screens, free resubmit button with warnings |
| [E4-09-UI](https://app.clickup.com/t/123nktk2w15) | Choice window and warnings design |
| [E4-09-TEST](https://app.clickup.com/t/123nktk2w16) | Return oldest first, choice window timeout, failed return keeps its clock, free resubmit rules |

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-09-01 | 1 | Integration | `test_TC_E4_09_01_grace_reminder_on_day_5_and_soft_delete_after_day_7` |
| TC-E4-09-02 | 2 | Feature | `test_TC_E4_09_02_owner_moves_stopped_ads_into_another_subscription_with_room` |
| TC-E4-09-03 | 3 | Integration | `test_TC_E4_09_03_new_grant_returns_stopped_ads_oldest_first_across_subscriptions` |
| TC-E4-09-04 | 3 | Feature | `test_TC_E4_09_04_returned_ad_runs_until_the_new_end_without_review` |
| TC-E4-09-05 | 3 | Feature | `test_TC_E4_09_05_return_notification_gives_places_left` |
| TC-E4-09-06 | 4 | Integration | `test_TC_E4_09_06_returned_pending_ad_reenters_the_queue_at_its_original_time` |
| TC-E4-09-07 | 5 | Integration | `test_TC_E4_09_07_failed_return_takes_no_place_and_keeps_its_own_clock` |
| TC-E4-09-08 | 6 | Integration | `test_TC_E4_09_08_choice_window_opens_when_ads_do_not_fit` |
| TC-E4-09-09 | 6 | Integration | `test_TC_E4_09_09_choice_window_warnings_at_open_24h_and_6h_before_end_once` |
| TC-E4-09-10 | 6 | Feature | `test_TC_E4_09_10_owner_choice_keeps_chosen_ads_and_removes_the_rest` |
| TC-E4-09-11 | 6 | Integration | `test_TC_E4_09_11_no_choice_keeps_the_oldest_and_removes_the_newest` |
| TC-E4-09-12 | 7 | Feature | `test_TC_E4_09_12_rejected_paid_ad_resubmits_to_its_own_subscription` |
| TC-E4-09-13 | 7 | Feature | `test_TC_E4_09_13_as_free_is_refused_while_the_subscription_has_room` |
| TC-E4-09-14 | 7 | Feature | `test_TC_E4_09_14_as_free_follows_free_slot_duration_media_and_restricted_rules` |
| TC-E4-09-15 | 7 | Feature | `test_TC_E4_09_15_owner_ad_response_shows_free_resubmit_with_blocked_by` |
