# E3-05 Pause, resume and delete

ClickUp: [E3-05 Pause, resume and delete](https://app.clickup.com/t/123nktk117u) (pulled 2026-12-08). Priority: P0. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stage: S8. Decisions: D9, D11, D14, D15, D23, D36.

User story: As an advertiser, I want to pause my ad, so that I can hide it without losing it.

## Acceptance criteria (word for word, as pulled; 3 to 6 replaced below)

1. The owner can pause an ad: visitors stop seeing it, but it stays with the owner.
2. Pausing does not stop the subscription clock or a free ad's duration.
3. The owner can delete their own ad. A deleted ad is soft deleted: it disappears for visitors and is kept for one month.
4. One month after deletion, the ad, its images and its reviews are removed permanently and automatically; the Admin cannot restore it.
5. Deleting an ad does not return its allowance, free or subscription.
6. The advertiser's stars stay as stored numbers after the ad's reviews are removed (E9-03).

## Criteria as decided 2026-12-14 (ClickUp to be rewritten)

1. Unchanged: the owner pauses a live ad; visitors stop seeing it; the owner resumes it.
2. Unchanged: pausing does not stop the clock; a paused ad expires on its date.
3. The owner can delete only an ad that was never approved (pending or rejected). An ad that was ever approved cannot be deleted; it can only be edited or paused, and the screen says so. A deleted ad is soft deleted and kept for one month.
4. One month after deletion, the ad, its values, revisions, contact events and files are removed permanently and automatically, and `AdPurged` is fired (Epic 9 removes its reviews). The Admin cannot restore it. (Epic 9: see docs/epic-9/PLAN.md D11.)
5. Deleting a never-approved ad frees its slot (a rejected ad has already freed it; a slot is never freed twice).
6. Unchanged: the advertiser's stars stay as stored numbers (Epic 9). (See docs/epic-9/PLAN.md D10, D11.)

## Design

- Pause: `live` to `paused`; resume: `paused` to `live` (`assertCanKeepAd`). The open revision is untouched.
- Delete: allowed only when `published_at` is null; else 409 `ads.delete_not_allowed`. Soft delete; uploads stay attached until the purge.
- `ads:purge` runs daily: ads with `deleted_at` older than one month are removed with their rows and files (reference check, D39); `AdPurged($adId)` after commit. This also purges ads replaced by a replacement.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `POST /api/v1/me/ads/{ad}/pause` | `api` | The owner ad, `paused` |
| `POST /api/v1/me/ads/{ad}/resume` | `api` | The owner ad, `live` |
| `DELETE /api/v1/me/ads/{ad}` | `api` | 200 with message `ad_deleted` |

## Frontend contract

Owner ad carries `"can_delete": false` for any ad that was ever approved. Delete answers 200 `{success: true, data: null, message}`.

## UI notes

Pause and Resume buttons on the owner ad; Delete shown only when `can_delete` is true, with a confirm dialog ("The ad is removed for good after one month"); for published ads a note in place of Delete: "A published ad cannot be deleted. You can edit it or pause it."

## Error codes (new)

`ads.delete_not_allowed` (409). Reused: `ads.invalid_state` (409).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-05-01 | 1 | Feature | `test_TC_E3_05_01_paused_ad_is_hidden_from_visitors_and_kept_for_the_owner` |
| TC-E3-05-02 | 1 | Feature | `test_TC_E3_05_02_resume_makes_the_ad_public_again` |
| TC-E3-05-03 | 2 | Integration | `test_TC_E3_05_03_paused_ad_expires_on_its_date` |
| TC-E3-05-04 | 3 | Feature | `test_TC_E3_05_04_owner_deletes_a_pending_ad` |
| TC-E3-05-05 | 3 | Feature | `test_TC_E3_05_05_ad_ever_approved_cannot_be_deleted` |
| TC-E3-05-06 | 5 | Feature | `test_TC_E3_05_06_deleting_a_pending_ad_frees_its_slot_once` |
| TC-E3-05-07 | 5 | Feature | `test_TC_E3_05_07_deleting_a_rejected_ad_frees_nothing_more` |
| TC-E3-05-08 | 4 | Integration | `test_TC_E3_05_08_purge_removes_ad_rows_and_files_after_one_month` |
| TC-E3-05-09 | 4 | Integration | `test_TC_E3_05_09_purge_fires_ad_purged_after_commit` |
| TC-E3-05-10 | all | Feature | `test_TC_E3_05_10_other_users_cannot_pause_resume_or_delete` |
| TC-E2-01-31 | 1 | Feature | `test_TC_E2_01_31_owner_pauses_and_resumes_in_hidden_category` |
| TC-E2-01-32 | 1 | Feature | `test_TC_E2_01_32_ad_page_shows_real_name_of_hidden_category` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-05-BE | [123nktk11by](https://app.clickup.com/t/123nktk11by) | Pause and resume; clocks keep running; soft delete by the owner; automatic permanent removal after one month, with images and reviews |
| E3-05-FE | [123nktk11bz](https://app.clickup.com/t/123nktk11bz) | Pause, resume and delete actions |
| E3-05-TEST | [123nktk11c0](https://app.clickup.com/t/123nktk11c0) | Paused ad is hidden from search; clocks are unaffected; the owner can delete an ad and it disappears from search; deleting returns no allowance; after one month the ad, its images and its reviews are removed permanently |
