# E9-05 Handle reports

ClickUp: [E9-05 Handle reports](https://app.clickup.com/t/123nktk1197) (pulled 2026-12-20). Priority: P1. Teams: BE, FE. Sprint: sprint-10. Decision status: Confirmed.

User story: As an Admin, I want a queue of reports, so that I can act on them.

## Acceptance criteria (word for word)

1. The queue shows the ad, reason, note and reporter.
2. The Admin marks a report handled, with an optional note, or suspends the ad (E3-08).
3. Status changes are audited.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E9-05-BE | [123nktk11gn](https://app.clickup.com/t/123nktk11gn) | Report queue and statuses |
| E9-05-FE | [123nktk11gp](https://app.clickup.com/t/123nktk11gp) | Report queue screen |
| E9-05-UI | [123nktk11gq](https://app.clickup.com/t/123nktk11gq) | Queue design |
| E9-05-TEST | [123nktk11gr](https://app.clickup.com/t/123nktk11gr) | Handling and suspending from a report are audited |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E9-05-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D11, D18, D19, D20 in [PLAN.md](PLAN.md).

1. Queue: open reports first, oldest first by default, paginated, filters status, reason and ad. Each item: report id, ad (id, title, status), reason (both languages), note, reporter (id, name), status, outcome, handling Admin, Admin note, dates.
2. A report is `open` or `handled`. Dismiss marks it handled with outcome `dismissed` and an optional Admin note.
3. Suspend from a report calls `SuspensionService::suspend` (E3-08) with a reason and mode, marks every open report on that ad handled with outcome `ad_suspended`, and needs `ads.suspend` as well as `reports.handle`; without `ads.suspend` it is 403 and dismiss still works.
4. Every status change writes an audit entry (one per report closed by a suspension). The reporter is not notified.
5. Open reports of a deleted ad stay in the queue with the ad marked deleted; the Admin dismisses them. On `AdPurged` the ad's reports are removed; their audit entries stay.
6. All queue routes need `reports.handle`.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/admin/reports` | `admin`, `reports.handle` | Report queue, paginated |
| `POST /api/v1/admin/reports/{report}/dismiss` | `admin`, `reports.handle` | The report, `handled`, `dismissed` |
| `POST /api/v1/admin/reports/{report}/suspend-ad` | `admin`, `reports.handle` and `ads.suspend` | The report, `handled`, `ad_suspended` |

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E9-05-01 | 1 | Feature | `test_TC_E9_05_01_queue_shows_ad_reason_note_and_reporter` |
| TC-E9-05-02 | 1 | Feature | `test_TC_E9_05_02_queue_is_open_first_oldest_first_and_filters` |
| TC-E9-05-03 | 2, 4 | Feature | `test_TC_E9_05_03_dismiss_with_a_note_is_audited` |
| TC-E9-05-04 | 3, 4 | Feature | `test_TC_E9_05_04_suspending_from_a_report_suspends_the_ad_and_closes_all_open_reports_with_audit` |
| TC-E9-05-05 | 3 | Feature | `test_TC_E9_05_05_suspend_needs_ads_suspend_and_dismiss_does_not` |
| TC-E9-05-06 | 5 | Feature | `test_TC_E9_05_06_open_reports_of_a_deleted_ad_stay_in_the_queue` |
| TC-E9-05-07 | 5 | Integration | `test_TC_E9_05_07_purge_removes_the_ads_reports_and_keeps_their_audit` |
| TC-E9-05-08 | 6 | Feature | `test_TC_E9_05_08_queue_needs_reports_handle` |
| TC-E9-05-09 | all | Integration | `test_TC_E9_05_09_permissions_sync_grants_the_ads_reviewer_only_on_creation_and_skips_a_missing_role` |
| TC-E9-05-10 | all | Integration | `test_TC_E9_05_10_authorization_seeder_gives_the_ads_reviewer_four_permissions` |
