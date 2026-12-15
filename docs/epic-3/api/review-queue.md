# Review queue API: queue, list, approve and reject (Epic 3, ticket #45)

All routes are Admin routes (Admin bearer token) and need the permission `ads.review`. Responses use the standard envelope. Scramble lists every endpoint at `/docs/api.json` with its `@errors`.

| Method and path | Result |
|---|---|
| `GET /api/v1/admin/ads/review-queue` | Page of queue items, oldest submission first |
| `GET /api/v1/admin/ads` | Page of ads (not deleted), newest first |
| `GET /api/v1/admin/ads/{ad}` | The ad as its owner sees it, plus `owner` and `review` |
| `POST /api/v1/admin/ads/{ad}/approve` | The live ad |
| `POST /api/v1/admin/ads/{ad}/reject` | The ad after the rejection (`reason` required, up to 1000 characters) |

## Queue

Items: pending ads (type `new`, or `resubmit` when the ad was rejected before) and ads with one open revision (type `edit`, `replace` or `correction`). Filters: `type`, `category_id` (the category and all its subcategories), `governorate_id`, `area_id`, `submitted_from` and `submitted_to` (Cairo dates `Y-m-d`; for a revision the date is when it was submitted). `per_page` 1 to 100, `meta` has `page`, `per_page`, `total`, `last_page`.

```json
{"ad_id": 123, "type": "edit", "submitted_at": "2026-12-20T10:00:00+02:00",
 "owner": {"id": 7, "name": "..."}, "category": {"id": 12, "name": "شقق"},
 "current": {"title": "شقة للإيجار"}, "proposed": {"title": "شقة مفروشة للإيجار"}, "changed": ["title"]}
```

A new ad has empty `current`, `proposed` and `changed`; the detail view shows its content.

## Approve

Only a pending ad. `published_at` is now; `expires_at` is the end of the Cairo day `free_ad_duration_days` days later. A category hidden after the ad was submitted does not block approval. Audited as `ad.approved`; the owner gets a queued email and `AdApproved` fires after commit.

An ad that is not pending is approved through its open revision (edit or replacement, see `edits.md`): status and dates stay, the answer is the ad (the new ad after a replacement). With nothing waiting for review the answer is 409 `ads.invalid_state`. Audited as `ad.approved` with the revision type.

## Reject

A pending ad becomes `rejected` with the reason; it stops holding its slot (the owner gets it back). When the ad is not pending but has an open revision, only the revision is rejected: the ad keeps its slot and its live version. Audited as `ad.rejected` with the reason; the owner gets a queued email with the reason and `AdRejected` fires after commit. The owner sees the reason in `rejection_reason` of `GET /api/v1/me/ads/{ad}`.

Errors: `validation.failed` (422), `ads.invalid_state` (409, nothing is waiting for review), `catalog.category_not_postable` (422, approve only), `http.not_found` (404), `auth.unauthenticated` (401), `auth.forbidden` (403).
