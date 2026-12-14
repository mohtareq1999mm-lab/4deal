# E3-08 Admin suspends an ad

ClickUp: [E3-08 Admin suspends an ad](https://app.clickup.com/t/123nktk117x) (pulled 2026-12-08). Priority: P1. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stage: S9. Decisions: D7, D22, D26, D27, D40.

User story: As an Admin, I want to suspend a harmful ad, so that buyers are protected.

## Acceptance criteria (word for word)

1. The Admin suspends an ad with a reason, and the owner is notified.
2. Only the Admin can reinstate it, and the allowance is not returned.

## Criteria as decided 2026-12-14

- Criterion 1: the Admin chooses a mode. `correction`: the owner may send up to 3 corrections, each reviewed, using no new slot; the third rejected correction makes the suspension final. `final`: the owner only sees the ad and the reason. Suspension cancels the open revision.
- Criterion 2: reinstating, or approving a correction, returns the ad to its state before suspension (`live` or `paused`), or to `expired` when its expiry date has passed. The clock keeps running during suspension; there is no compensation. The slot is not returned. A final suspension stops holding its slot one month after the ad was last published, and never while renewal is off.

## Design

- Suspend (`live` or `paused` only): store `status_before_suspension`, `suspension_mode`, `suspension_reason`, `correction_count` = 0; cancel the open revision; audit `ad.suspended`; mail and `AdSuspended` after commit.
- Correction: `PUT /api/v1/me/ads/{ad}` on a `correction` suspension creates a `correction` revision (409 `ads.invalid_state` when final); approval restores the state (D27); rejection increments `correction_count`; at 3 the mode becomes `final`.
- Reinstate: audit `ad.reinstated`; mail and `AdReinstated` after commit.

## Endpoints

Admin (guard `admin`, permission `ads.suspend`):

| Method and path | Body | Result |
|---|---|---|
| `POST /api/v1/admin/ads/{ad}/suspend` | `reason` (required, up to 1000), `mode` (`correction` or `final`) | The ad |
| `POST /api/v1/admin/ads/{ad}/reinstate` | | The ad |

## Frontend contract

Owner ad: `"status": "suspended", "suspension": {"mode": "correction", "reason": "...", "corrections_left": 2}`.

## UI notes

Admin: Suspend dialog with a required reason and the two modes explained; Reinstate button. Owner: suspended card with the reason; "Send a correction (2 left)" for `correction`; no actions for `final`.

## Error codes

Reused: `ads.invalid_state` (409).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-08-01 | 1 | Feature | `test_TC_E3_08_01_admin_suspends_with_reason_and_mode` |
| TC-E3-08-02 | 1 | Feature | `test_TC_E3_08_02_owner_is_emailed_and_suspension_is_audited` |
| TC-E3-08-03 | 1 | Feature | `test_TC_E3_08_03_suspension_cancels_the_open_revision` |
| TC-E3-08-04 | 2 | Feature | `test_TC_E3_08_04_owner_cannot_reinstate_or_act_on_a_final_suspension` |
| TC-E3-08-05 | 2 | Feature | `test_TC_E3_08_05_reinstate_returns_to_previous_state` |
| TC-E3-08-06 | 2 | Feature | `test_TC_E3_08_06_reinstate_after_expiry_date_gives_expired` |
| TC-E3-08-07 | 2 | Feature | `test_TC_E3_08_07_suspension_never_returns_the_slot` |
| TC-E3-08-08 | 1 | Feature | `test_TC_E3_08_08_correction_is_reviewed_without_a_new_slot` |
| TC-E3-08-09 | 1 | Feature | `test_TC_E3_08_09_third_rejected_correction_makes_it_final` |
| TC-E3-08-10 | 2 | Feature | `test_TC_E3_08_10_final_slot_frees_one_month_after_publication_only_with_renewal_on` |
| TC-E3-08-11 | all | Feature | `test_TC_E3_08_11_suspend_routes_need_ads_suspend` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-08-BE | [123nktk11c7](https://app.clickup.com/t/123nktk11c7) | Suspend with reason, Admin-only reinstate, notification, audit |
| E3-08-FE | [123nktk11c8](https://app.clickup.com/t/123nktk11c8) | Suspend and reinstate actions, reason shown to the owner |
| E3-08-TEST | [123nktk11c9](https://app.clickup.com/t/123nktk11c9) | Owner cannot reinstate; allowance is not returned |
