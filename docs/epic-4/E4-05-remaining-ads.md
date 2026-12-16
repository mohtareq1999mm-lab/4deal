# E4-05 Remaining ads

ClickUp: [E4-05 Remaining ads](https://app.clickup.com/t/123nktk1184) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an advertiser, I want to see how many ads I have left, so that I can plan.

## Acceptance criteria (word for word)

1. Remaining ads equal the package's ads minus the ads placed under the subscription; the number is calculated, not stored.
2. The user sees remaining ads and the end date in the dashboard.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-05-BE | [123nktk11cy](https://app.clickup.com/t/123nktk11cy) | Remaining ads calculated from the subscription's ads |
| E4-05-FE | [123nktk11cz](https://app.clickup.com/t/123nktk11cz) | Remaining ads and end date in the dashboard |
| E4-05-TEST | [123nktk11d0](https://app.clickup.com/t/123nktk11d0) | Counts stay correct after rejection, pause, deletion and expiry |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-05-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D3, D23 in [PLAN.md](PLAN.md).

- Remaining = `ads_count` minus ads holding a place: pending (including waiting), live, paused, suspended, and expired ads in their grace period. A rejected ad, or one deleted before approval, gives its place back. Calculated, never stored.
- Dashboard: one card per subscription with state, start, end, ads used and left, home page places used and left. The Epic 3 free allowance card appears on the user's own dashboard only.
- An approved gift before its start shows "Gift from 4Deal: <package>. Starts <date>, ends <date>."

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-05-01 | 1 | Integration | `test_TC_E4_05_01_remaining_counts_pending_live_paused_suspended_and_expired_in_grace` |
| TC-E4-05-02 | 1 | Feature | `test_TC_E4_05_02_rejection_and_delete_before_approval_give_the_place_back` |
| TC-E4-05-03 | 1 | Integration | `test_TC_E4_05_03_parallel_creates_never_exceed_ads_count` |
| TC-E4-05-04 | 1 | Integration | `test_TC_E4_05_04_positions_stay_stable_after_a_rejection` |
| TC-E4-05-05 | 2 | Feature | `test_TC_E4_05_05_dashboard_shows_one_card_per_subscription` |
| TC-E4-05-06 | 2 | Feature | `test_TC_E4_05_06_free_allowance_card_shows_on_the_owner_dashboard` |
| TC-E4-05-07 | 3 | Feature | `test_TC_E4_05_07_gift_before_start_shows_starts_and_ends_dates` |
