# Ads API: pause, resume, renew, delete, expiry and purge (Epic 3, ticket #48)

All routes need a signed-in user (user bearer token). Another user's ad, an unknown ad and a deleted ad answer 404. Scramble lists each endpoint with its `@errors` at `/docs/api.json`.

| Method and path | Result |
|---|---|
| `POST /api/v1/me/ads/{ad}/pause` | The owner ad, `paused` (from `live` only) |
| `POST /api/v1/me/ads/{ad}/resume` | The owner ad, `live` (from `paused` only) |
| `POST /api/v1/me/ads/{ad}/renew` | The owner ad, `live` (from `expired` only) |
| `DELETE /api/v1/me/ads/{ad}` | 200 `{success: true, data: null, message}` |

## Pause and resume

Pausing hides the ad from visitors; the owner still sees it. The open revision is untouched and the clock keeps running: a paused ad expires on its date. A hidden category does not block either action. Resume of an ad past its `expires_at` answers 409 `ads.invalid_state`. Wrong status: 409 `ads.invalid_state`.

## Delete

Only an ad that was never approved (`can_delete` true: pending or rejected). An ad that was ever approved answers 409 `ads.delete_not_allowed`; the screen says it can be edited or paused. The delete is soft and frees the slot at once (a rejected ad had already freed it; a slot is never freed twice). `ads:purge` removes the ad for good one month later.

## Renew

Checks, in order: status `expired` (409 `ads.invalid_state`), renewal on (409 `ads.renewal_disabled`), `renewable_at` reached (409 `ads.renew_not_yet`, date in `errors.renewable_at`), no open revision (409 `ads.revision_pending`), category accepts new ads (422 `catalog.category_not_postable`, hidden category refused), content valid for the current form (422 `ads.needs_edit`, `errors.fields` has the same keys as `validation.failed`). Success: no review, no new slot, `published_at` is now, `expires_at` the end of the Cairo day `free_ad_duration_days` days later.

## Scheduled commands

| Command | When | Does |
|---|---|---|
| `ads:expire` | daily 00:05 Africa/Cairo | `live` and `paused` ads with `expires_at` passed become `expired`; `AdExpired` after commit |
| `ads:purge` | daily 00:00 | ads deleted more than one month ago are removed with values, revisions, media, contact events and files (a file another ad still uses is kept); `AdPurged` after commit |

## New error codes

`ads.delete_not_allowed` (409), `ads.renewal_disabled` (409), `ads.renew_not_yet` (409), `ads.revision_pending` (409), `ads.needs_edit` (422).
