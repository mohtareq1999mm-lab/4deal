# N4 Reminder schedule

User story: As the platform, we want each reminder sent once, so that users are not spammed.

## Criteria

1. One reminder per subject and milestone, stored with a unique key (for example subscription and "ends in 7 days").
2. Running the job twice sends nothing twice.
3. Milestones use Africa/Cairo dates.
4. Epic 4 uses it for the package ending reminders, the day-5 grace reminder and the choice-window warnings.

Teams: BE. Old ids: E10-05-BE, E10-05-TEST ("run twice, run across midnight, run after a missed day").
