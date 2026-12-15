# Edits, replacement and resubmission API (Epic 3, ticket #47)

Both routes need a signed-in user (user bearer token) and only reach the user's own ads (another user's ad answers 404). Responses use the standard envelope. Scramble lists them at `/docs/api.json` with their `@errors`. One validator, `AdInput`, serves create, edit, replace and resubmit.

| Method and path | Body | Result |
|---|---|---|
| `PUT /api/v1/me/ads/{ad}` | The create fields without `category_id` | The owner ad (200) |
| `POST /api/v1/me/ads/{ad}/replace` | The create fields with the new `category_id` | The owner ad with `open_revision` of type `replace` (200) |

## Edit (`PUT`)

- Validated against the ad's current category (a hidden category is allowed). An edit never changes the category; a `category_id` in the body is ignored. After an Admin move, the new category's required fields and gallery limits apply now.
- Pending ad: changed in place, keeps its place in the queue.
- Rejected ad that was never approved: changed, back to `pending`, takes a slot again (409 `ads.no_free_slot` and it stays rejected when none is free). `rejection_reason` is kept in the row, so the Admin queue shows the item as `resubmit`; the owner response shows `rejection_reason` only while the ad is `rejected`.
- Live, paused or expired ad: the approved version stays as it is. The change waits as one open `edit` revision; a new edit supersedes it (the superseded revision's own new files are cleaned after 7 days). No slot, no change of `published_at` or `expires_at`.
- Suspended ad: 409 `ads.invalid_state` (corrections come with the suspension ticket).
- Media: `gallery` and `media` list `media_uploads` ids. An id already used by the ad's files (`upload_id` in the owner ad's `gallery` and `media` items) or by its open revision is kept; any other id is a new upload and is verified as on create. Files left out are dropped when the change is approved and deleted after commit through the reference check.

## Replace (`POST`)

Only a live, paused or expired ad (else 409 `ads.invalid_state`). The category must accept new ads (422 `catalog.category_not_postable`). The replacement waits as one `replace` revision (it supersedes an open one). On approval a new ad is created with a new id and slug, status of the old ad (or `expired` when the inherited `expires_at` has passed), `published_at` and `expires_at` inherited, the same owner and slot; the old ad is soft-deleted with `replaced_by_id` (its link answers 404). The approve response is the new ad.

## Revision payload

`ad_revisions.payload` is the `AdInput` output: `title`, `description`, `price`, `area_id`, `phone`, `whatsapp`, `show_phone`, `show_whatsapp` (same names and types as the ad attributes), `values` (field id to value; media fields list upload ids or links), `gallery` (upload ids), plus `category_id` for a replacement. The review queue diff compares each payload key with the same key of the live ad (`AdSnapshot`; arrays by keys and values, scalars strictly).

## Owner ad additions

`open_revision` is `{id, type, status, submitted_at, proposed, reason}` for the open revision, or for the newest revision when it was rejected (`status` `rejected`, with `reason`) until the next edit; else null. Gallery and media items carry `upload_id` next to `id`.

## Approval and rejection

`POST /api/v1/admin/ads/{ad}/approve` on an ad that is not pending approves its open revision (see `review-queue.md`). An edit writes the common fields, the gallery and media, and the values of the fields in the ad's current form; it never writes `category_id`, and values of fields no longer in the form stay stored and are ignored. Status and dates never change. The reject endpoint rejects the revision; the live version stays and its files go after 7 days (`ads:clean-media`).

Errors: `ads.invalid_state` (409), `ads.no_free_slot` (409), `catalog.category_not_postable` (422), `validation.failed` (422), `locations.must_be_area` (422), `ads.contact_required` (422), `media.invalid_upload` (422), `http.not_found` (404), `auth.unauthenticated` (401).
