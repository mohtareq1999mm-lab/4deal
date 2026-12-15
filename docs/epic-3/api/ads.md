# Ads API: create an ad, my ads and my allowance (Epic 3, ticket #44)

All routes need a signed-in user (user bearer token, no Admin permission). Responses use the standard envelope. Scramble lists every endpoint at `/docs/api.json` with its `@errors`.

| Method and path | Result |
|---|---|
| `POST /api/v1/ads` | 201, the owner ad (status `pending`, source `free`) |
| `GET /api/v1/me/ads` | Page of the user's own ads, filter `status`, `per_page`, `page` |
| `GET /api/v1/me/ads/{ad}` | The owner ad; another user's ad answers 404 |
| `GET /api/v1/me/allowance` | `{slots, used, free, renews_monthly, duration_days}` |

## Create

1. Read the form: `GET /api/v1/categories/{id}/form` (a visible leaf subcategory).
2. Upload files: `POST /api/v1/ads/uploads`, `PUT` each file, keep the `upload_id`s (see `media.md`).
3. `POST /api/v1/ads`:

```json
{"category_id": 12, "title": "شقة للإيجار", "description": "...", "price": 9000, "area_id": 30,
 "phone": "01001234567", "whatsapp": null, "show_phone": true, "show_whatsapp": false,
 "values": {"41": 3, "42": [7, 9]}, "media": {"45": [101, "https://youtu.be/dQw4w9WgXcQ"]}, "gallery": [101, 102]}
```

Rules (one validator, `AdInput`, shared by every later write path): title 5 to 120 characters, description up to 5000, price empty or a whole number of at least 1, `area_id` a visible area, numbers are Egyptian mobiles stored as `+20XXXXXXXXXX`, at least one number present and shown, `values` follow the category form (required fields, types, options), gallery and media lists follow the field limits; an upload made for the gallery cannot be used in a media field, nor the reverse.

Order of checks: the category and the content (422), the uploads (422 `media.invalid_upload`, a failed stored file is deleted), then one transaction that locks the category row (`catalog.category_not_postable`), takes a slot under the user row lock (409 `ads.no_free_slot`) and writes the ad, its values and its media.

Errors: `validation.failed` (422, `errors.values.{field_id}`, `errors.gallery`), `catalog.category_not_postable` (422), `locations.must_be_area` (422), `ads.contact_required` (422), `media.invalid_upload` (422, `errors.uploads`), `ads.no_free_slot` (409), `auth.unauthenticated` (401).

## Allowance

A slot is held by every ad that is not deleted and not rejected. A "final" suspended ad stops holding its slot one month after `published_at`, only while `free_allowance_renews_monthly` is on. `free` is never below 0: lowering `free_ad_slots` keeps existing ads and blocks new ones until `used` is under the limit.

## Owner ad

`id`, `status`, `source`, `title`, `description`, `price`, `category {id, name}`, `area {id, name, governorate}`, `contact {phone, whatsapp, show_phone, show_whatsapp}`, `values {field_id: value}`, `gallery [{id, kind, url}]`, `media {field_id: [{id, kind, url}]}`, `published_at`, `expires_at`, `renewable_at` (an expired ad while renewal is on), `open_revision` (`{id, type, submitted_at}` or null), `rejection_reason`, `suspension` (`{mode, reason}` or null), `can_delete` (never approved), `submitted_at`.
