# E3-04 Edit a live ad

ClickUp: [E3-04 Edit a live ad](https://app.clickup.com/t/123nktk117t) (pulled 2026-12-08). Priority: P0. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stage: S7. Decisions: D16 to D22, D39; see [Revisions and replacement](PLAN.md#revisions-and-replacement).

User story: As an advertiser, I want to correct my ad, so that its information stays right.

## Acceptance criteria (word for word)

1. Every edit goes back to the Admin for approval.
2. Visitors keep seeing the last approved version until the edit is approved.
3. An edit does not use allowance and does not restart the ad's duration.
4. If an edit is rejected, the approved version stays live.
5. The owner can edit and resubmit as often as needed.

## Criteria as decided 2026-12-14 (added; ClickUp to be rewritten)

6. An edit never changes the category. To change the category the owner replaces the ad: a new ad in the same slot, reviewed, keeping the old ad's publication and expiry dates. Reviews, views and contact counts do not carry over; the old ad is deleted when the replacement is approved.
7. The owner can edit a live, paused or expired ad. Editing keeps existing media and can add new uploads.
8. After an Admin move, the new category's required fields and gallery limits apply at the next edit; the ad stays live until then.

## Design

- Edit of a published ad (`live`, `paused`, `expired`): an `edit` revision with the full proposed data as JSON; the ad's status does not change; a new edit supersedes the open revision.
- Edit of a never-approved `pending` ad: changes it in place; it keeps its queue position.
- Validation against the ad's current category: `assertCanKeepAd` (hidden allowed), `CategoryFieldValidator::rules` and `missingRequired`, key-based gallery check. `gallery` lists kept media ids and new upload ids.
- Approval (D19): applies title, description, price, area, contact, gallery and media, and values of fields in the current form; never writes `category_id`. Files dropped from the ad are deleted after commit through the reference check.
- Replace (D20): `replace` revision with `category_id`; `assertCanReceiveNewAd` on submit and at approval; on approval a new ad is created (status from the old ad, or `expired` if the inherited `expires_at` has passed), the old ad is soft-deleted with `replaced_by_id`, the slot passes to the new ad.
- Expiry keeps the open revision; approving it applies the content and the ad stays expired.

## Endpoints

| Method and path | Guard | Body | Result |
|---|---|---|---|
| `PUT /api/v1/me/ads/{ad}` | `api` | Same fields as create, without `category_id`; `gallery` and `media` mix kept media ids and upload ids | The owner ad with `open_revision` |
| `POST /api/v1/me/ads/{ad}/replace` | `api` | Same fields as create, with `category_id` | The owner ad with `open_revision` of type `replace` |

## Frontend contract

`"open_revision": {"id": 88, "type": "edit", "status": "open", "submitted_at": "...", "proposed": {...}}`. After a rejection: `{"status": "rejected", "reason": "..."}` until the next edit. `"needs_update": ["41"]` lists required fields missing after a move.

## UI notes

Edit screen prefilled with the proposed data when a revision is open, else the approved data; banner "Waiting for approval. Visitors still see the approved version."; rejected banner with the reason; a separate "Replace ad" action with a warning: "This creates a new ad. Reviews and counts of the old ad are not kept."; notice: "Files of a rejected change are deleted after 7 days."; after a move, missing fields are marked.

## Error codes

Reused: `ads.invalid_state` (409), `catalog.category_not_postable` (422), `media.invalid_upload` (422), `validation.failed` (422).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-04-01 | 1 | Feature | `test_TC_E3_04_01_edit_of_live_ad_creates_an_open_revision` |
| TC-E3-04-02 | 2 | Feature | `test_TC_E3_04_02_visitors_see_the_approved_version_until_approval` |
| TC-E3-04-03 | 3 | Feature | `test_TC_E3_04_03_edit_uses_no_slot_and_keeps_dates` |
| TC-E3-04-04 | 4 | Feature | `test_TC_E3_04_04_rejected_edit_keeps_the_approved_version_live` |
| TC-E3-04-05 | 5 | Feature | `test_TC_E3_04_05_new_edit_supersedes_the_open_revision` |
| TC-E3-04-06 | 6 | Feature | `test_TC_E3_04_06_edit_cannot_change_the_category` |
| TC-E3-04-07 | 6 | Feature | `test_TC_E3_04_07_approved_replacement_is_a_new_ad_with_inherited_dates` |
| TC-E3-04-08 | 6 | Feature | `test_TC_E3_04_08_old_ad_is_soft_deleted_and_its_link_answers_404` |
| TC-E3-04-09 | 6 | Feature | `test_TC_E3_04_09_replacement_of_expired_ad_stays_expired` |
| TC-E3-04-10 | 7 | Feature | `test_TC_E3_04_10_edit_keeps_existing_media_and_adds_uploads` |
| TC-E3-04-11 | 7 | Integration | `test_TC_E3_04_11_file_used_by_live_ad_or_open_revision_survives_every_cleanup` |
| TC-E3-04-12 | 8 | Feature | `test_TC_E3_04_12_approval_after_a_move_never_changes_category_and_ignores_old_values` |
| TC-E3-04-13 | 2 | Feature | `test_TC_E3_04_13_approved_edit_on_expired_ad_keeps_it_expired` |
| TC-E3-04-14 | 1 | Integration | `test_TC_E3_04_14_rejected_revision_files_are_deleted_after_7_days` |
| TC-E2-01-31 | 1 | Feature | `test_TC_E2_01_31_owner_edits_in_hidden_category` |
| TC-E2-04-11 | 8 | Feature | `test_TC_E2_04_11_images_kept_after_move_and_reduced_at_next_edit` |
| TC-E2-06-07 | 1 | Feature | `test_TC_E2_06_07_add_remove_rename_field_while_ads_are_live` |
| TC-E2-06-08 | 8 | Feature | `test_TC_E2_06_08_new_required_field_asked_at_next_edit` |
| TC-E2-06-12 | 8 | Feature | `test_TC_E2_06_12_old_values_after_move_handled_at_next_edit` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-04-BE | [123nktk11bu](https://app.clickup.com/t/123nktk11bu) | Keep a pending edit apart from the live version |
| E3-04-FE | [123nktk11bv](https://app.clickup.com/t/123nktk11bv) | Edit screen and a "waiting for approval" label |
| E3-04-UI | [123nktk11bw](https://app.clickup.com/t/123nktk11bw) | Edit states design |
| E3-04-TEST | [123nktk11bx](https://app.clickup.com/t/123nktk11bx) | Visitors see the old version until approval; a rejected edit keeps the live version |
