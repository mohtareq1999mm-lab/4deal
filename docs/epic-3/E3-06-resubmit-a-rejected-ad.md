# E3-06 Resubmit a rejected ad

ClickUp: [E3-06 Resubmit a rejected ad](https://app.clickup.com/t/123nktk117v) (pulled 2026-12-08). Priority: P0. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stage: S7. Decisions: D8, D9, D21.

User story: As an advertiser, I want to fix and resend a rejected ad, so that I can still publish it.

## Acceptance criteria (word for word)

1. The owner can edit a rejected ad and send it again, using the allowance that came back.

## Criteria as decided 2026-12-14

- A rejected ad that was never approved is edited and sent again with `PUT /api/v1/me/ads/{ad}`: it returns to `pending` and takes a slot again. With no free slot it stays rejected and the answer is 409 `ads.no_free_slot`.
- A rejected edit, replacement or correction of a published ad is sent again as a new revision; it uses no slot.

## Design

- Same validation as create, against the ad's current category with `assertCanKeepAd` (hidden allowed).
- Slot check under the user row lock, as on create.
- The rejection reason stays visible until the resubmission.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `PUT /api/v1/me/ads/{ad}` | `api` | Rejected never-approved ad: back to `pending` |

## Frontend contract

Owner ad: `"status": "rejected", "rejection_reason": "...", "can_delete": true`, plus the allowance (`GET /api/v1/me/allowance`) to show free slots before resending.

## UI notes

Rejected ad card with the reason and an Edit action; before sending: "This uses 1 of your free ads (1 left)."; when no slot is free, the send button is disabled with the reason.

## Error codes

Reused: `ads.no_free_slot` (409), `ads.invalid_state` (409).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-06-01 | 1 | Feature | `test_TC_E3_06_01_rejected_ad_is_edited_and_sent_back_to_review` |
| TC-E3-06-02 | 1 | Feature | `test_TC_E3_06_02_resubmission_takes_a_slot_again` |
| TC-E3-06-03 | 1 | Feature | `test_TC_E3_06_03_resubmission_with_no_free_slot_is_refused` |
| TC-E3-06-04 | 1 | Feature | `test_TC_E3_06_04_slot_count_stays_correct_through_reject_and_resend` |
| TC-E3-06-05 | 1 | Feature | `test_TC_E3_06_05_rejected_revision_of_published_ad_is_resent_without_slot` |
| TC-E2-01-31 | 1 | Feature | `test_TC_E2_01_31_owner_resubmits_in_hidden_category` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-06-BE | [123nktk11c1](https://app.clickup.com/t/123nktk11c1) | Resubmission using the returned allowance |
| E3-06-FE | [123nktk11c2](https://app.clickup.com/t/123nktk11c2) | Show the rejection reason and the edit action |
| E3-06-TEST | [123nktk11c3](https://app.clickup.com/t/123nktk11c3) | Reject, edit, resend; the allowance count stays correct |
