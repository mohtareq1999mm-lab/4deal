# E1-13 Scheduler and queue foundation

ClickUp: https://app.clickup.com/t/123nktk12qn (updated 2026-12-03). Stage: S4. Tickets: #4, #6.

User story: As the team, we want one reliable place for background work, so that emails, expiry and reminders run without manual steps.

## Acceptance criteria (word for word)

1. A scheduler runs every minute and starts jobs that handle "what is due" (E1-08).
2. The queue runs on Redis with automatic fallback to the database (existing decision), and code emails have their own priority. Two workers run all the time, one for each connection, so a job pushed to the database during a Redis outage is still processed. The cache also falls back from Redis to the database.
3. Jobs are safe to run twice and do not overlap. A failed job is recorded and raises an alert.
4. Failed-job alert: the first failure alerts at once; after that one summary at most every 2 hours; after 4 alert emails the alerts stop; the counter resets after 1 hour without failures. The alert email does not use the queue, and its recipient is a value in .env.
5. The server's time zone data is kept up to date.
6. First users of this foundation: email sending, pending-account expiry, ad and package expiry, reminders, queue rotation.

## Design

`queue.default=failover` (redis, database), `cache.default=failover` (redis, database). Supervisor runs `queue:work redis --queue=high,default` and `queue:work database --queue=high,default` (documented in `docs/agent/`). `FailedJobAlerter` (counter in cache) sends with `Mail::sendNow` to `ALERT_EMAIL`. Scheduler in `routes/console.php`; jobs use `ShouldBeUnique` or `withoutOverlapping`.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-13-01 | 1 | Integration | `test_TC_E1_13_01_scheduler_registers_due_jobs_every_minute` |
| TC-E1-13-02 | 2 | Integration | `test_TC_E1_13_02_queue_falls_back_to_database_when_redis_fails` |
| TC-E1-13-03 | 2 | Integration | `test_TC_E1_13_03_cache_works_when_redis_store_throws` |
| TC-E1-13-04 | 2 | manual | Two Supervisor workers run and a database job is processed during a Redis outage |
| TC-E1-13-05 | 3 | Integration | `test_TC_E1_13_05_job_run_twice_changes_nothing` |
| TC-E1-13-06 | 3 | Integration | `test_TC_E1_13_06_failed_job_is_recorded_and_alerts_without_queue` |
| TC-E1-13-07 | 4 | Unit | `test_TC_E1_13_07_first_failure_alerts_at_once` |
| TC-E1-13-08 | 4 | Unit | `test_TC_E1_13_08_summary_at_most_every_2_hours` |
| TC-E1-13-09 | 4 | Unit | `test_TC_E1_13_09_alerts_stop_after_4_emails` |
| TC-E1-13-10 | 4 | Unit | `test_TC_E1_13_10_counter_resets_after_1_hour_without_failures` |
| TC-E1-13-11 | 5 | manual | tzdata update is part of the server runbook |
| TC-E1-13-12 | 6 | manual | Later epics use the scheduler (checked per epic) |
