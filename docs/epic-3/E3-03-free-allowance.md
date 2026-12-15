# E3-03 Free allowance

ClickUp: [E3-03 Free allowance](https://app.clickup.com/t/123nktk117r) (pulled 2026-12-08). Priority: P0. Teams: BE, FE. Sprint: sprint-3. Decision status: Confirmed. Stages: S2 (settings), S4 (slots), S8 (expiry and renew). Decisions: D5 to D13; see [Free allowance slots](PLAN.md#free-allowance-slots).

User story: As a new advertiser, I want free ads, so that I can start without paying.

## Acceptance criteria (word for word, as pulled; replaced below)

1. The Admin sets how many free ads a user has, how long each runs, and whether the allowance renews monthly.
2. The free cycle starts on the user's registration date and repeats monthly.
3. A free ad's duration starts when the Admin approves it.
4. An expired free ad does not give its place back in the same cycle; the place reopens in the next cycle when renewal is on.
5. When a place reopens, the owner can edit the expired ad and resubmit it; once approved it goes live again without using a new ad.

## Criteria as decided 2026-12-14 (slot model; ClickUp to be rewritten)

1. The Admin sets the number of free ad slots (default 2), how many days each free ad runs (default 10) and whether renewal is on (default on). A duration change applies to new publications only.
2. There is no account-wide cycle. Each ad has its own month, counted from the date it was last published (first approval or renewal).
3. A free ad's duration starts when it is published: at the Admin's first approval, or when the owner renews it.
4. Submitting an ad takes a slot. A published ad keeps its slot, also when expired; only rejection, or deleting an ad that was never approved, frees one. A free ad is never deleted automatically.
5. An expired ad does not come back by itself. One month after its last publication, and only while renewal is on, the owner presses "Renew": an unchanged, still valid ad goes live without review and uses no new slot. A changed ad is edited first (reviewed, stays expired), then renewed.
6. With renewal off, expired ads cannot be renewed and the screen says a package is needed.

## Design

- Settings: `free_ad_slots` (int, 2, 0 to 100), `free_ad_duration_days` (int, 10, 1 to 365), `free_allowance_renews_monthly` (bool, true), all public and Admin-editable.
- `AllowanceService::heldSlots(User)`: ads not soft-deleted, status not `rejected`, excluding `final` suspensions whose month since `published_at` has passed while renewal is on.
- `expires_at` = `BusinessTime::endOfDay(published_at + free_ad_duration_days)`. `ads:expire` runs daily and sets `expired` on `live` and `paused` ads past `expires_at`; `AdExpired` after commit.
- Renew checks in order: status `expired` (409 `ads.invalid_state`), renewal on (409 `ads.renewal_disabled`), `renewable_at` reached (409 `ads.renew_not_yet`), no open revision (409 `ads.revision_pending`), category accepts new ads (422 `catalog.category_not_postable`, category row locked), values and gallery valid for the current form (422 `ads.needs_edit` with `errors.fields`).
- `renewable_at` = `BusinessTime::monthlyCycle(published_at, 1)` when the ad is expired and renewal is on, else null.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/me/allowance` | `api` | `{slots, used, free, renews_monthly, duration_days}` |
| `POST /api/v1/me/ads/{ad}/renew` | `api` | The owner ad, status `live` |

## Frontend contract

```json
{"slots": 2, "used": 2, "free": 0, "renews_monthly": true, "duration_days": 10}
```

Owner ad: `"status": "expired", "published_at": "2026-12-01T12:00:00+02:00", "expires_at": "2026-12-11T23:59:59+02:00", "renewable_at": "2027-01-01T00:00:00+02:00"`.

## UI notes

Allowance card ("2 of 2 free ads used"); expired ad card with "You can renew on 1 January" or an enabled Renew button; when renewal is off: "Free renewal is off. A package is needed to publish again."; a refused renewal that needs an edit opens the edit screen with the missing fields marked.

## Error codes (new)

`ads.renewal_disabled` (409), `ads.renew_not_yet` (409), `ads.revision_pending` (409), `ads.needs_edit` (422). Reused: `ads.no_free_slot` (409), `ads.invalid_state` (409), `catalog.category_not_postable` (422).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-03-01 | 1 | Feature | `test_TC_E3_03_01_admin_sets_slots_duration_and_renewal` |
| TC-E3-03-02 | 4 | Feature | `test_TC_E3_03_02_submitting_takes_a_slot_and_no_free_slot_is_refused` |
| TC-E3-03-03 | 4 | Integration | `test_TC_E3_03_03_parallel_submits_cannot_pass_the_slot_limit` |
| TC-E3-03-04 | 4 | Feature | `test_TC_E3_03_04_expired_ad_keeps_its_slot` |
| TC-E3-03-05 | 1 | Feature | `test_TC_E3_03_05_lowering_slots_keeps_existing_ads_and_blocks_new_ones` |
| TC-E3-03-06 | 3 | Feature | `test_TC_E3_03_06_duration_starts_at_publication_and_ends_at_cairo_day_end` |
| TC-E3-03-07 | 1 | Feature | `test_TC_E3_03_07_duration_change_applies_to_new_publications_only` |
| TC-E3-03-08 | 4 | Integration | `test_TC_E3_03_08_expire_command_moves_live_and_paused_ads_to_expired` |
| TC-E3-03-09 | 5 | Feature | `test_TC_E3_03_09_renew_before_one_month_is_refused_with_the_date` |
| TC-E3-03-10 | 5 | Feature | `test_TC_E3_03_10_renew_after_one_month_goes_live_without_review_or_slot` |
| TC-E3-03-11 | 5 | Feature | `test_TC_E3_03_11_renew_needs_edit_when_required_field_missing` |
| TC-E3-03-12 | 6 | Feature | `test_TC_E3_03_12_renew_is_refused_when_renewal_is_off` |
| TC-E3-03-13 | 5 | Unit | `test_TC_E3_03_13_renewable_at_uses_the_monthly_cycle_on_the_31st` |
| TC-E3-03-14 | 5 | Feature | `test_TC_E3_03_14_renew_with_open_revision_is_refused` |
| TC-E2-01-29 | 3 | Integration | `test_TC_E2_01_29_ads_under_hidden_category_expire_normally` |
| TC-E2-01-31 | 5 | Feature | `test_TC_E2_01_31_renewal_in_hidden_category_is_refused` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-03-BE | [123nktk11bp](https://app.clickup.com/t/123nktk11bp) | Free allowance rules, cycle from registration date, reopening of places |
| E3-03-FE | [123nktk11bq](https://app.clickup.com/t/123nktk11bq) | Allowance display, resubmit an expired free ad |
| E3-03-UI | [123nktk11br](https://app.clickup.com/t/123nktk11br) | Allowance and expired-ad screens |
| E3-03-TEST | [123nktk11bt](https://app.clickup.com/t/123nktk11bt) | Cycle boundaries, expiry, reopening, no new ad used on resubmit |
