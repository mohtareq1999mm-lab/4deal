# E9-04 Report an ad

ClickUp: [E9-04 Report an ad](https://app.clickup.com/t/123nktk1196) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-10. Decision status: Confirmed.

User story: As a user, I want to report an ad, so that harmful content gets reviewed.

## Acceptance criteria (word for word)

1. A logged-in user picks a reason from a list the Admin manages and may add a note.
2. A user has at most one open report per ad.
3. The number of reports alone never suspends an ad.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E9-04-BE | [123nktk11gh](https://app.clickup.com/t/123nktk11gh) | Report reasons, reports, one open report per user per ad |
| E9-04-FE | [123nktk11gj](https://app.clickup.com/t/123nktk11gj) | Report action and form |
| E9-04-UI | [123nktk11gk](https://app.clickup.com/t/123nktk11gk) | Report form design |
| E9-04-TEST | [123nktk11gm](https://app.clickup.com/t/123nktk11gm) | Duplicate report refused; many reports do not suspend the ad |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E9-04-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D16, D17, D20 in [PLAN.md](PLAN.md).

1. Report reasons have Arabic and English names, a sort order and an active flag. The Admin (`report_reasons.manage`, Super Admin only) creates, edits and deactivates them; a reason in use is never deleted. Users see only active reasons, in order.
2. Any logged-in user except the owner (403 `reports.own_ad`) may report a public ad, with an active reason and an optional note of at most 1000 characters.
3. A second open report by the same user on the same ad is 409 `reports.already_open`. After it is handled, the user may report again.
4. Reports never change the ad, however many there are.
5. Report creation is limited to 10 per user per hour; the 11th answers 429.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/report-reasons` | none | Active reasons, in order |
| `POST /api/v1/ads/{ad}/reports` | `api`, 10 an hour | 201, the report, `open` |
| `GET /api/v1/admin/report-reasons` | `admin`, `report_reasons.manage` | All reasons |
| `POST /api/v1/admin/report-reasons` | `admin`, `report_reasons.manage` | 201, the reason |
| `PUT /api/v1/admin/report-reasons/{reason}` | `admin`, `report_reasons.manage` | The reason (names, order, active) |

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E9-04-01 | 1 | Feature | `test_TC_E9_04_01_admin_manages_reasons_and_users_see_only_active_ones` |
| TC-E9-04-02 | 1 | Feature | `test_TC_E9_04_02_a_reason_in_use_can_be_deactivated_not_deleted` |
| TC-E9-04-03 | 2 | Feature | `test_TC_E9_04_03_logged_in_user_reports_a_public_ad_with_a_reason_and_note` |
| TC-E9-04-04 | 2 | Feature | `test_TC_E9_04_04_owner_cannot_report_their_own_ad` |
| TC-E9-04-05 | 2 | Feature | `test_TC_E9_04_05_inactive_reason_and_long_note_are_refused` |
| TC-E9-04-06 | 3 | Feature | `test_TC_E9_04_06_duplicate_open_report_is_refused` |
| TC-E9-04-07 | 3 | Feature | `test_TC_E9_04_07_user_may_report_again_after_handling` |
| TC-E9-04-08 | 4 | Feature | `test_TC_E9_04_08_many_reports_do_not_suspend_the_ad` |
| TC-E9-04-09 | 5 | Feature | `test_TC_E9_04_09_tenth_report_in_an_hour_passes_and_the_eleventh_is_429` |
| TC-E9-04-10 | 1 | Feature | `test_TC_E9_04_10_reason_management_needs_report_reasons_manage` |
