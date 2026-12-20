# E8-02 Admin control of the queue

ClickUp: [E8-02 Admin control of the queue](https://app.clickup.com/t/123nktk118w) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-8. Decision status: Confirmed.

User story: As an Admin, I want to pin and reorder ads in a category, so that I can step in when needed.

## Acceptance criteria (word for word)

1. The Admin sees a category's paid ads in their current order.
2. The Admin can pin an ad, change the order and change the hours each ad holds the first place.
3. Pinned ads stay in place until unpinned.
4. Every change is audited.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-02-BE | [123nktk11fd](https://app.clickup.com/t/123nktk11fd) | Pin, reorder and turn length |
| E8-02-FE | [123nktk11fe](https://app.clickup.com/t/123nktk11fe) | Queue management screen |
| E8-02-UI | [123nktk11ff](https://app.clickup.com/t/123nktk11ff) | Queue screen design |
| E8-02-TEST | [123nktk11fg](https://app.clickup.com/t/123nktk11fg) | A pinned ad stays first through a rotation; changes appear in the audit log |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-02-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D4, D5, D6, D20 in [PLAN.md](PLAN.md).

1. With `placements.manage`, the Admin sees a leaf category's queue: pinned ads in their order, then the rotating queue in its current order, with the current turn's start, and the `top_of_category_hours` value with a link to the setting (D4).
2. The Admin pins only ads in the queue; no limit; pinned ads stay first in the Admin's order and skip the rotation (D5).
3. The Admin reorders the pinned block and the rotating queue; a reorder does not restart the current turn (D6).
4. A pin is removed when the ad leaves the queue.
5. Every pin, unpin and reorder writes an audit entry with old and new values.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-02-01 | 1 | Feature | `test_TC_E8_02_01_admin_sees_pinned_then_queue_order_with_turn_hours` |
| TC-E8-02-02 | 1 | Feature | `test_TC_E8_02_02_queue_screen_needs_placements_manage` |
| TC-E8-02-03 | 2 | Feature | `test_TC_E8_02_03_pinned_ad_stays_first_through_a_rotation` |
| TC-E8-02-04 | 2 | Feature | `test_TC_E8_02_04_ad_outside_the_queue_cannot_be_pinned` |
| TC-E8-02-05 | 3 | Feature | `test_TC_E8_02_05_reorder_does_not_restart_the_current_turn` |
| TC-E8-02-06 | 4 | Feature | `test_TC_E8_02_06_pin_is_removed_when_the_ad_leaves_the_queue` |
| TC-E8-02-07 | 5 | Feature | `test_TC_E8_02_07_pin_unpin_and_reorder_are_audited` |
