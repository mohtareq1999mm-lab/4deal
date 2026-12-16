# N4 Reminder schedule

User story: As the platform, we want each reminder sent once, so that users are not spammed.

## Criteria

1. One reminder per subject and milestone, stored with a unique key (for example subscription and "ends in 7 days").
2. Running the job twice sends nothing twice.
3. Milestones use Africa/Cairo dates.
4. Epic 4 uses it for the package ending reminders, the day-5 grace reminder and the choice-window warnings.

Teams: BE. Old ids: E10-05-BE, E10-05-TEST ("run twice, run across midnight, run after a missed day").

## Test cases

Criterion numbers refer to the numbered criteria above. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E11-04-01 | 1 | Integration | `test_TC_E11_04_01_reminder_is_sent_once_per_subject_and_milestone` |
| TC-E11-04-02 | 2 | Integration | `test_TC_E11_04_02_second_and_parallel_runs_send_nothing` |
| TC-E11-04-03 | 3 | Integration | `test_TC_E11_04_03_run_across_cairo_midnight_sends_once` |
| TC-E11-04-04 | 3 | Integration | `test_TC_E11_04_04_run_after_a_missed_day_sends_once` |
