# E8-05 Admin override

ClickUp: [E8-05 Admin override](https://app.clickup.com/t/123nktk118z) (pulled 2026-12-20). Priority: P1. Teams: BE, FE. Sprint: sprint-9. Decision status: Confirmed.

User story: As an Admin, I want to place any ad on the home page even when its package does not allow it, so that I can promote it on my own decision.

## Acceptance criteria (word for word)

1. The Admin can place any live ad, including a free one, with a start and an end to the hour.
2. The placement is marked "Admin override", is not removed when a subscription ends, and does not count against a package's number.
3. Every override is audited.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-05-BE | [123nktk11ft](https://app.clickup.com/t/123nktk11ft) | Override placement flag and rules |
| E8-05-FE | [123nktk11fu](https://app.clickup.com/t/123nktk11fu) | Override option in the placement screen |
| E8-05-TEST | [123nktk11fv](https://app.clickup.com/t/123nktk11fv) | A free ad placed by override stays until its end time; the audit entry exists |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-05-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D9, D17, D20 in [PLAN.md](PLAN.md).

1. With `placements.manage`, the Admin places any live, visible ad, a free one included, with a start and an end to the hour, Cairo time.
2. The placement is marked override; it is not ended by a subscription end, does not count against a package's number, and ends only at its own end time. It shows only while its ad is live and visible.
3. An ad has at most one active home placement (D17).
4. Every override writes an audit entry.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-05-01 | 1 | Feature | `test_TC_E8_05_01_admin_places_a_free_ad_by_override` |
| TC-E8-05-02 | 2 | Feature | `test_TC_E8_05_02_override_stays_until_its_end_time` |
| TC-E8-05-03 | 2 | Feature | `test_TC_E8_05_03_override_survives_a_subscription_end_and_does_not_count` |
| TC-E8-05-04 | 3 | Feature | `test_TC_E8_05_04_override_on_an_ad_with_a_placement_is_refused` |
| TC-E8-05-05 | 4 | Feature | `test_TC_E8_05_05_override_is_audited` |
