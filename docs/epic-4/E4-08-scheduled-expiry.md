# E4-08 Scheduled expiry

ClickUp: [E4-08 Scheduled expiry](https://app.clickup.com/t/123nktk1187) (pulled 2026-12-15). Priority: P0. Teams: BE. Sprint: sprint-5. Decision status: Confirmed.

User story: As the platform, we want expiry to happen by itself, so that nobody ends subscriptions by hand.

## Acceptance criteria (word for word)

1. A daily job ends subscriptions and free ads whose time has come, using Africa/Cairo business time.
2. Running the job twice has no extra effect.
3. Ads stop immediately, and search and placement update accordingly.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-08-BE | [123nktk11d8](https://app.clickup.com/t/123nktk11d8) | Daily expiry job that can safely run twice |
| E4-08-TEST | [123nktk11d9](https://app.clickup.com/t/123nktk11d9) | Run twice, run around midnight, run after a missed day |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-08-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D11, D18, D19, D25 in [PLAN.md](PLAN.md).

- One idempotent hourly command `subscriptions:tick`: purchase day-8 starts and gift starts, ending subscriptions and stopping their ads, the day-5 grace reminder, the soft delete after day 7, choice-window warnings (open, 24 hours, 6 hours before the end) and the automatic pick.
- Free ads keep the Epic 3 `ads:expire`.
- Visitors never see a paid ad past its end: the read filter on `expires_at` covers the gap between runs.
- Deletions are soft deletes purged after one month by `ads:purge`. No ad is deleted while a choice window is open.
