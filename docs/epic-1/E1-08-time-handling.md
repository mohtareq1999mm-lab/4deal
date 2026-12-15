# E1-08 Time handling

ClickUp: https://app.clickup.com/t/123nktk117e. Stage: S4. Ticket: #5.

User story: As the team, we want one clear rule for time, so that expiry and reminders happen on the right day.

## Acceptance criteria (word for word)

1. All timestamps are stored in UTC.
2. Business dates and times use Africa/Cairo from one configuration value, never a fixed offset. UTC storage and the business time zone are separate settings.
3. Everyone sees times in Cairo time, and transaction times say so.
4. A "day" is a calendar day in Cairo. Every expiry (ads, packages, coupons) ends at 23:59:59 Cairo time on the due day. Coupon start and end dates follow the same rule.
5. Scheduled jobs run every minute on "what is due" and are safe to run twice. An expired item stops showing even if a job is late, because display checks the expiry time directly.
6. Monthly cycles ~~(for example free ads) are calendar months counted from activated_at~~. If the day does not exist in a month, the last day of that month is used.
   - Changed 2026-12-14 (Epic 3 decision): a monthly cycle is a calendar month counted from a given date. For free ads that date is the ad's last publication (first approval or renewal), not `activated_at`. `BusinessTime::monthlyCycle()` is unchanged and is called with that date. See [Free allowance slots](../epic-3/PLAN.md#free-allowance-slots).
7. The server keeps its time zone database up to date. One simple test covers a clock-change day.

## Interface

`Support/Time/BusinessTime`: `now()`, `startOfDay()`, `endOfDay()`, `fromCairoDate()`, `monthlyCycle()`. Config: `app.timezone=UTC`, `app.business_timezone=Africa/Cairo`. The API sends UTC ISO 8601; the frontend shows Cairo time; date filters take Cairo dates.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-08-01 | 1 | Integration | `test_TC_E1_08_01_timestamps_are_stored_in_utc` |
| TC-E1-08-02 | 2 | Unit | `test_TC_E1_08_02_business_timezone_comes_from_one_config_value` |
| TC-E1-08-03 | 3 | manual | Times shown in Cairo and marked as such (FE) |
| TC-E1-08-04 | 4 | Unit | `test_TC_E1_08_04_end_of_cairo_day_near_midnight` |
| TC-E1-08-05 | 5 | Integration | `test_TC_E1_08_05_job_run_twice_changes_nothing` |
| TC-E1-08-06 | 5 | Integration | `test_TC_E1_08_06_expired_item_hidden_when_job_is_late` |
| TC-E1-08-07 | 6 | Unit | `test_TC_E1_08_07_cycle_from_31st_clamps_to_month_end` (Feb 28 and 29, Mar 31, Apr 30, May 31) |
| TC-E1-08-08 | 7 | Unit | `test_TC_E1_08_08_clock_change_day` |
| TC-E1-08-09 | 7 | manual | Server tzdata update is part of the server runbook |
