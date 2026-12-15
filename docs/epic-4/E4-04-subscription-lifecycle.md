# E4-04 Subscription lifecycle

ClickUp: [E4-04 Subscription lifecycle](https://app.clickup.com/t/123nktk1183) (pulled 2026-12-15). Priority: P0. Teams: BE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an advertiser, I want my subscription to start when my first paid ad goes live, so that I do not lose days.

## Acceptance criteria (word for word)

1. A subscription is created when the Admin approves a payment (Epic 5) and starts as approved, not started.
2. It starts when its first paid ad is approved and live, and the period runs from that moment.
3. Paid ads have no duration of their own; they stay live until the subscription ends.
4. When the period ends, every ad under the subscription stops immediately.
5. A user can hold subscriptions to different packages at the same time.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-04-BE | [123nktk11cv](https://app.clickup.com/t/123nktk11cv) | Subscription states, start rule, end rule, stopping of ads |
| E4-04-FE | [123nktk11cw](https://app.clickup.com/t/123nktk11cw) | Subscription status and dates in the dashboard |
| E4-04-TEST | [123nktk11cx](https://app.clickup.com/t/123nktk11cx) | Approved but not started, start on first live ad, end stops every ad |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-04-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D4, D6, D8, D14, D15, D20 in [PLAN.md](PLAN.md).

- `SubscriptionService::grant` creates every subscription: the gift now, Epic 5 later. Sources `purchase` and `admin_gift`. States `approved`, `active`, `ended`.
- A purchase starts when its first ad is published, or at 00:00 Cairo on day 8 after the grant. It ends at the end of the Cairo day `period_days` after the start.
- A gift runs from the Admin's start date to the Admin's end date and takes no ads before its start (409 `subscriptions.not_started`).
- A paid ad's `expires_at` is the subscription's end. When the subscription ends, its published ads become `expired`; pending ones wait outside the review queue. The owner has a 7-day grace period (E4-09).
- Paused and suspended paid ads keep their place until the end.
