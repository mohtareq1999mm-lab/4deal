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
| E4-04-BE | [123nktk11cv](https://app.clickup.com/t/123nktk11cv) | Subscription grant, states, first-ad or day-8 start, end rule, stopping of ads |
| E4-04-FE | [123nktk11cw](https://app.clickup.com/t/123nktk11cw) | Subscription status and dates in the dashboard |
| E4-04-TEST | [123nktk11cx](https://app.clickup.com/t/123nktk11cx) | Approved but not started, start on first live ad or day 8, end stops every ad |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-04-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D4, D6, D8, D14, D15, D20 in [PLAN.md](PLAN.md).

- `SubscriptionService::grant` creates every subscription: the gift now, Epic 5 later. Sources `purchase` and `admin_gift`. States `approved`, `active`, `ended`.
- A purchase starts when its first ad is published, or at 00:00 Cairo on day 8 after the grant. It ends at the end of the Cairo day `period_days` after the start.
- A gift runs from the Admin's start date to the Admin's end date and takes no ads before its start (409 `subscriptions.not_started`).
- A paid ad's `expires_at` is the subscription's end. When the subscription ends, its published ads become `expired`; pending ones wait outside the review queue. The owner has a 7-day grace period (E4-09).
- Paused and suspended paid ads keep their place until the end.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E4-04-01 | 1 | Integration | `test_TC_E4_04_01_grant_creates_an_approved_subscription_with_copied_values` |
| TC-E4-04-02 | 2 | Feature | `test_TC_E4_04_02_purchase_starts_when_its_first_ad_is_published` |
| TC-E4-04-03 | 2 | Integration | `test_TC_E4_04_03_purchase_starts_at_midnight_cairo_on_day_8` |
| TC-E4-04-04 | 2 | Integration | `test_TC_E4_04_04_end_is_the_end_of_the_cairo_day_period_days_after_start` |
| TC-E4-04-05 | 3 | Feature | `test_TC_E4_04_05_gift_takes_no_ad_before_its_start_with_409` |
| TC-E4-04-06 | 4 | Feature | `test_TC_E4_04_06_paid_ad_expires_at_is_the_subscription_end` |
| TC-E4-04-07 | 4 | Integration | `test_TC_E4_04_07_end_stops_published_ads_and_holds_pending_ads_out_of_the_queue` |
| TC-E4-04-08 | 5 | Integration | `test_TC_E4_04_08_paused_and_suspended_paid_ads_keep_their_place_until_the_end` |
| TC-E4-04-09 | 1 | Feature | `test_TC_E4_04_09_user_holds_several_subscriptions_with_separate_counts` |
