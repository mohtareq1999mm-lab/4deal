# E3-01 Create an ad

ClickUp: [E3-01 Create an ad](https://app.clickup.com/t/123nktk117p) (pulled 2026-12-08). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-3. Decision status: Confirmed. Stages: S3, S4. Decisions: D5, D7, D8, D31 to D34, D37, D38, D44.

User story: As an advertiser, I want to fill in an ad for a category, so that visitors can find it.

## Acceptance criteria (word for word)

1. The user picks a category, fills its fields, adds media and sets a location.
2. Contact details are set per ad: WhatsApp, phone or both, and the advertiser chooses to show or hide them.
3. The user chooses whether the ad uses the free allowance or an active subscription with ads remaining.
4. A new ad enters pending review and is not visible to visitors.

## Criteria as decided 2026-12-14

- Criterion 1: the category must be a visible leaf subcategory (`assertCanReceiveNewAd`). Values follow the category's merged form (`CategoryFieldValidator`). Media is uploaded first through presigned URLs and sent as upload ids ([Presigned media uploads](PLAN.md#presigned-media-uploads)). The location is one visible area.
- Criterion 2: each ad has its own `phone` and `whatsapp` numbers (Egyptian mobiles) and a show flag for each. At least one number must be present and shown.
- Criterion 3: Epic 3 builds the free allowance only. The ad's `source` is `free`. The subscription choice is added by the packages epic.
- Criterion 4: a new ad takes a slot and is `pending`. It is not public.

## Design

- Table `ads` (see PLAN.md D23 and IMPLEMENTATION.md S2): `user_id`, `category_id`, `area_id`, `status`, `source`, `title`, `description`, `price`, `phone`, `whatsapp`, `show_phone`, `show_whatsapp`, `submitted_at`, `published_at`, `expires_at`, soft deletes.
- `ad_field_values`: one typed row per value (Epic 2 ADR 0011); a multiple-choice value is one row per option.
- `ad_media`: the gallery (`category_field_id` null) and the values of images and video fields; position; upload key or YouTube link.
- Create runs in one transaction: lock the user row and check a free slot (409 `ads.no_free_slot`), lock the category row and run `assertCanReceiveNewAd`, then write the ad, values and media, and mark the uploads attached.
- Rules: title 5 to 120 characters; description up to 5000; price optional whole number, minimum 1; `area_id` through `LocationRules::assertArea`; `values.{field_id}` through `CategoryFieldValidator::rules`, plus `missingRequired`; gallery and media fields through the key-based check (D38).
- Uploads: `POST /api/v1/ads/uploads` returns presigned PUT URLs; each upload is verified before the create transaction (owner, unattached, exists, real size, first bytes).

## Endpoints

User (guard `api`):

| Method and path | Body | Result |
|---|---|---|
| `POST /api/v1/ads/uploads` | `category_id`, `field_id` (null for the gallery), `files: [{kind: image or video, size, mime}]` | 201 `[{upload_id, url, headers, expires_at}]` |
| `POST /api/v1/ads` | `category_id`, `title`, `description`, `price`, `area_id`, `phone`, `whatsapp`, `show_phone`, `show_whatsapp`, `values: {field_id: value}`, `gallery: [upload_id]`, `media: {field_id: [upload_id or YouTube link]}` | 201 the owner ad, status `pending` |
| `GET /api/v1/me/ads` | `status` filter | Paginated owner ads |
| `GET /api/v1/me/ads/{ad}` | | The owner ad |
| `GET /api/v1/me/allowance` | | `{slots, used, free, renews_monthly}` |

## Frontend contract

```json
{"id": 123, "status": "pending", "source": "free", "title": "شقة للإيجار", "price": 9000,
 "category": {"id": 12, "name": "شقق"}, "area": {"id": 30, "name": "مدينة نصر", "governorate": {"id": 1, "name": "القاهرة"}},
 "contact": {"phone": "+201001234567", "whatsapp": null, "show_phone": true, "show_whatsapp": false},
 "values": {"41": 3, "42": [7, 9]}, "gallery": [{"id": 5, "url": "https://.../uploads/.../a.webp"}],
 "published_at": null, "expires_at": null, "renewable_at": null, "open_revision": null,
 "rejection_reason": null, "suspension": null, "can_delete": true}
```

- The form comes from `GET /api/v1/categories/{category}/form` (Epic 2).
- Upload flow: ask for URLs, `PUT` each file to `url` with `headers`, then send the `upload_id`s.
- Prefill `phone` and `whatsapp` from the account mobile and `area_id` from the account area.

## UI notes

Ad form in Arabic and English: category picker (leaf subcategories only), dynamic fields, gallery uploader showing the limits (count, size, formats), video input when the category allows it, area picker, contact box with two numbers and two show switches, slot counter ("1 of 2 free ads used"). Notice under the uploader: "Files you upload but do not use are deleted after 24 hours." After submit: "Your ad is waiting for review."

## Error codes (new)

`ads.no_free_slot` (409), `ads.contact_required` (422), `media.invalid_upload` (422). Reused: `catalog.category_not_postable` (422), `locations.must_be_area` (422), `validation.failed` (422).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-01-01 | 1 | Feature | `test_TC_E3_01_01_user_creates_an_ad_with_values_media_and_area` |
| TC-E3-01-02 | 1 | Feature | `test_TC_E3_01_02_missing_required_field_is_refused` |
| TC-E3-01-03 | 1 | Feature | `test_TC_E3_01_03_category_must_be_a_visible_leaf` |
| TC-E3-01-04 | 1 | Feature | `test_TC_E3_01_04_area_must_be_a_visible_area` |
| TC-E3-01-05 | 2 | Feature | `test_TC_E3_01_05_at_least_one_contact_number_must_be_shown` |
| TC-E3-01-06 | 2 | Feature | `test_TC_E3_01_06_contact_numbers_and_flags_are_stored_per_ad` |
| TC-E3-01-07 | 4 | Feature | `test_TC_E3_01_07_new_ad_is_pending_and_not_public` |
| TC-E3-01-08 | 1 | Feature | `test_TC_E3_01_08_upload_request_returns_presigned_urls_within_limits` |
| TC-E3-01-09 | 1 | Feature | `test_TC_E3_01_09_upload_request_over_count_size_or_format_is_refused` |
| TC-E3-01-10 | 1 | Integration | `test_TC_E3_01_10_upload_of_another_user_or_already_attached_is_refused` |
| TC-E3-01-11 | 1 | Integration | `test_TC_E3_01_11_missing_oversized_or_wrong_bytes_upload_is_refused_and_deleted` |
| TC-E3-01-12 | 1 | Feature | `test_TC_E3_01_12_video_limit_zero_blocks_uploads_and_youtube_links` |
| TC-E3-01-13 | 1 | Integration | `test_TC_E3_01_13_cleanup_deletes_unattached_uploads_after_24_hours` |
| TC-E3-01-14 | 1 | Feature | `test_TC_E3_01_14_upload_endpoint_is_throttled_per_user` |
| TC-E3-01-15 | 3 | Feature | `test_TC_E3_01_15_ad_source_is_free` |
| TC-E3-01-16 | 1 | Feature | `test_TC_E3_01_16_price_is_optional_whole_and_at_least_one` |
| TC-E2-07-10 | 1 | manual (Epic 7) | Filter ads by location |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-01-BE | [123nktk11be](https://app.clickup.com/t/123nktk11be) | Ad creation, validation by category fields, media, per-ad contact settings |
| E3-01-FE | [123nktk11bf](https://app.clickup.com/t/123nktk11bf) | Ad form built from the category's fields |
| E3-01-UI | [123nktk11bg](https://app.clickup.com/t/123nktk11bg) | Ad form design in both languages |
| E3-01-TEST | [123nktk11bh](https://app.clickup.com/t/123nktk11bh) | Required fields, media limits, contact show or hide, ad enters pending review |
