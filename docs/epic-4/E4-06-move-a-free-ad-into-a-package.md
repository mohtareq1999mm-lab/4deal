# E4-06 Move a free ad into a package

ClickUp: [E4-06 Move a free ad into a package](https://app.clickup.com/t/123nktk1185) (pulled 2026-12-15). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-5. Decision status: Confirmed.

User story: As an advertiser, I want to move a free ad into my package without rewriting it, so that I keep my work.

## Acceptance criteria (word for word)

1. Moving needs no Admin review when the ad's current content is already approved.
2. The ad's duration resets and now follows the subscription; if it is the first paid ad, the subscription starts.
3. The free place opens immediately, so the user can post another free ad with a fresh free duration; the number of free ads stays as the Admin set it.
4. The screen asks for confirmation, because the subscription may start now.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-06-BE | [123nktk11d1](https://app.clickup.com/t/123nktk11d1) | Move rules: no review, follows the subscription's end, subscription start, free place reopened |
| E4-06-FE | [123nktk11d2](https://app.clickup.com/t/123nktk11d2) | Move action with a confirmation step |
| E4-06-UI | [123nktk11d3](https://app.clickup.com/t/123nktk11d3) | Confirmation design |
| E4-06-TEST | [123nktk11d4](https://app.clickup.com/t/123nktk11d4) | First paid ad starts the subscription; free count never exceeds the Admin's number |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-06-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D24, D29 in [PLAN.md](PLAN.md).

- Live, paused or expired ads with approved content move with no review. The ad leaves its free slot at once; its `expires_at` becomes the subscription's end; a live or expired ad is published now (this starts an approved purchase); a paused ad stays paused. An open revision stays open.
- A pending ad can move and stays pending. If it is then rejected, its place returns to the subscription, not to a free slot.
- Checks: unlocked category (422 `catalog.category_not_postable`), media within the package limits (422 `ads.needs_edit`), room (409 `subscriptions.no_ads_left`). Suspended and rejected ads cannot move (409 `ads.invalid_state`).
- No move back from a package to free, except the free resubmit of a rejected paid ad (D29).

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-06-01 | 1 | Feature | `test_TC_E4_06_01_live_ad_moves_without_review_and_is_published_now` |
| TC-E4-06-02 | 1 | Feature | `test_TC_E4_06_02_paused_ad_moves_and_stays_paused` |
| TC-E4-06-03 | 1 | Feature | `test_TC_E4_06_03_free_slot_is_free_at_once_after_the_move` |
| TC-E4-06-04 | 1 | Feature | `test_TC_E4_06_04_move_into_an_approved_purchase_starts_it` |
| TC-E4-06-05 | 1 | Feature | `test_TC_E4_06_05_open_revision_stays_open_after_the_move` |
| TC-E4-06-06 | 2 | Feature | `test_TC_E4_06_06_pending_ad_moves_and_rejection_returns_the_place_to_the_subscription` |
| TC-E4-06-07 | 3 | Feature | `test_TC_E4_06_07_move_into_a_locked_restricted_category_is_refused` |
| TC-E4-06-08 | 3 | Feature | `test_TC_E4_06_08_media_over_package_limits_answers_needs_edit` |
| TC-E4-06-09 | 3 | Feature | `test_TC_E4_06_09_full_subscription_answers_no_ads_left` |
| TC-E4-06-10 | 3 | Feature | `test_TC_E4_06_10_suspended_and_rejected_ads_cannot_move` |
| TC-E4-06-11 | 4 | Feature | `test_TC_E4_06_11_paid_ad_cannot_move_back_to_free` |
