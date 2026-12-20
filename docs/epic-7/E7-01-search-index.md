# E7-01 Search index

ClickUp: [E7-01 Search index](https://app.clickup.com/t/123nktk118m) (pulled 2026-12-20). Priority: P0. Teams: BE. Sprint: sprint-7. Decision status: Confirmed.

GitHub: #100 (engine and index), #101 (hidden rule). Spec #99.

User story: As the platform, we want the search engine to mirror the live ads, so that visitors only find ads they may see.

## Acceptance criteria (word for word)

1. Only live ads are in the index.
2. The index updates when an ad is approved, edited and approved, paused, expired, suspended or moved.
3. The whole index can be rebuilt from the database.
4. A failed update is retried and visible to the team.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-01-BE | [123nktk11em](https://app.clickup.com/t/123nktk11em) | Indexing on ad events, full rebuild command, Docker setup |
| E7-01-TEST | [123nktk11en](https://app.clickup.com/t/123nktk11en) | Every state change updates the index; a rebuild returns the same results |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-01-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D1, D3, D4, D5, D14, D15, D17, D21, D22 in [PLAN.md](PLAN.md).

1. Meilisearch through Scout. `docker-compose.yml` runs only Meilisearch (official image, pinned version, master key from `.env`, data volume, healthcheck, `127.0.0.1:7700`, `restart: unless-stopped`); `.env.example` has the search keys; CI runs a Meilisearch service.
2. One `ads` index holds only ads that are live, not past `expires_at`, and visible: the category with all its ancestors and the area with its governorate are not hidden (D14). Each document holds the fields of D4.
3. Every save of the ad row reindexes the ad on the queue (approve, edit approve, pause, resume, stop, renew, move into a package, reject, expire, suspend, reinstate, delete, purge). A queued job reindexes the affected ads after an Admin move, a category subtree move, and a rename, hide or show of a category, area or option.
4. Hiding a category or location that holds live ads answers 409 `catalog.hide_has_live_ads` or `locations.hide_has_live_ads` with `meta.live_ads_count`; the Admin confirms with `confirm: true`. With no affected ads, hiding works at once.
5. `php artisan ads:reindex` builds a fresh index from the database and swaps it in; search stays up during the rebuild and returns the same results afterwards.
6. Index jobs: 5 tries with a growing backoff; a final failure lands in `failed_jobs` and sends the failed-job alert email.
7. `php artisan search:check` runs every minute; it emails `ALERT_EMAIL` when search goes down, every 30 minutes while down, and once when it is back (a down mail that could not be sent is tried again on the next run, and no recovery mail follows it). `--test-alert` sends a test email and fails with exit code 1 when `ALERT_EMAIL` is empty.

## Test cases

Criterion numbers refer to "Criteria as decided", in order. Write each test before its code. Search tests run against a real Meilisearch.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-01-01 | 2 | Integration | `test_TC_E7_01_01_only_live_unexpired_visible_ads_are_indexed` |
| TC-E7-01-02 | 3 | Integration | `test_TC_E7_01_02_approve_edit_approve_pause_resume_expire_suspend_and_reinstate_update_the_index` |
| TC-E7-01-03 | 3 | Integration | `test_TC_E7_01_03_admin_move_and_category_subtree_move_reindex_with_new_ancestors` |
| TC-E7-01-04 | 2, 3 | Integration | `test_TC_E7_01_04_hiding_and_showing_a_category_or_area_removes_and_restores_its_ads` |
| TC-E7-01-05 | 4 | Feature | `test_TC_E7_01_05_hiding_with_live_ads_needs_confirmation_and_reports_the_count` |
| TC-E7-01-06 | 5 | Integration | `test_TC_E7_01_06_reindex_rebuilds_the_same_results_without_an_empty_index` |
| TC-E7-01-07 | 6 | Integration | `test_TC_E7_01_07_a_failed_index_update_is_retried_and_alerted` |
| TC-E7-01-08 | 7 | Feature | `test_TC_E7_01_08_search_check_alerts_once_on_down_and_once_on_recovery` |
| TC-E7-01-09 | 7 | Feature | `test_TC_E7_01_09_test_alert_sends_one_email_and_fails_without_alert_email` |
| TC-E7-01-10 | 3 | Integration | `test_TC_E7_01_10_an_ad_save_succeeds_while_the_engine_is_down` |
| TC-E7-01-11 | 7 | Feature | `test_TC_E7_01_11_search_check_alerts_when_the_engine_is_healthy_but_rejects_the_search` |
| TC-E7-01-12 | 7 | Feature | `test_TC_E7_01_12_search_check_alerts_when_the_index_is_lost_and_is_up_with_an_empty_index` |
| TC-E7-01-13 | 7 | Feature | `test_TC_E7_01_13_a_down_alert_that_could_not_be_sent_is_retried_and_sends_no_recovery_mail` |

Rewritten Epic 2 and Epic 3 cases (D18): TC-E2-01-27 (ads under a hidden category are not in search) is TC-E7-01-04; TC-E2-01-34 (reindex after `CategorySubtreeMoved`) is TC-E7-01-03.
