# Admin move API: single move and batch move (Epic 3, ticket #50)

All routes are Admin routes (Admin bearer token) and need the permission `ads.move`. Responses use the standard envelope. Scramble lists every endpoint at `/docs/api.json` with its `@errors`.

| Method and path | Body | Result |
|---|---|---|
| `POST /api/v1/admin/ads/{ad}/move` | `category_id` | The ad in its new category (same shape as `GET /api/v1/admin/ads/{ad}`) |
| `POST /api/v1/admin/ads/move-batches` | `target_category_id`, and `ad_ids` or `source_category_id` | 202 with the batch |
| `GET /api/v1/admin/ads/move-batches/{batch}` | | The batch with its progress |

## Single move

The target must accept new ads (a visible leaf subcategory), checked with the category row locked. The ad's `category_id` changes at once. The ad keeps its status, dates, gallery, values and open revision; values of fields that are not in the new form stay saved and are hidden. The owner sees the new form's required fields at the next edit. Moving an ad to the category it is already in changes nothing (no audit entry, no email).

The move is audited as `ad.moved` (old and new category), the owner gets a queued email in their language and `AdMoved` (ad id, old and new category id) fires after commit.

## Batch move

Send `target_category_id` and either `ad_ids` (1 to 1000 ids) or `source_category_id` (every ad of that category that is not deleted, found when the job runs; it must differ from the target). The target is checked when the request arrives (422 `catalog.category_not_postable`) and again for each ad. The request answers 202 and the queued `MoveAdBatch` job moves each ad in its own transaction, with one `ad.moved` entry and one `AdMoved` event per ad. Each owner gets one summary email for the batch, not one per ad.

An ad that cannot move (deleted meanwhile, or the target stopped accepting ads) is listed in `failed` and does not stop the others.

```json
{"id": 4, "status": "done", "target_category": {"id": 15, "name": "فيلات"}, "total": 40, "moved": 38,
 "failed": [{"ad_id": 101, "code": "catalog.category_not_postable"}]}
```

`status` is `queued`, `running`, `done` or `failed` (the job crashed). `total` is the number of ads found; `moved` leaves out ads that already sat in the target.

Errors: `validation.failed` (422), `catalog.category_not_postable` (422), `http.not_found` (404), `auth.unauthenticated` (401), `auth.forbidden` (403).
