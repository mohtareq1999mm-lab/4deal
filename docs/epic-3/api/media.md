# Media uploads API (Epic 3, ticket #43)

Ad images and video do not pass through the API server. The client asks for presigned URLs, sends each file straight to storage, then sends the upload ids when it creates or edits an ad (PLAN D37 to D39).

## Flow

1. `POST /api/v1/ads/uploads` (signed-in user, 20 requests a minute per user).

   Body: `category_id`, `field_id` (an images or video field of the category, or `null` for the gallery) and `files: [{kind, size, mime}]`. `kind` is `image` or `video`, `size` is in bytes, `mime` is `image/jpeg`, `image/png`, `image/webp` or `video/mp4`.

   The server checks count, size and format against the limits of that field (`MediaRules::limits()`: the field's own `max_files` and `max_size_mb`, else the settings). A limit of 0 files refuses every upload, and YouTube links too (they count in the same list). A video field in link mode takes no upload.

   Answer: `data.uploads`, one entry per file in the order sent: `upload_id`, `method` (`PUT`), `url`, `headers`, `expires_at` (10 minutes).

2. The client sends `PUT {url}` with the raw bytes as the body and the returned `headers`. This step goes to storage (R2 or this server), not to the API, so Scalar cannot try it.

3. Create, edit, replace and resubmit (stories E3-01, E3-04, E3-06) send the `upload_id`s, and the ids of media they keep. Before it writes, the server checks each upload:
   - it belongs to this user and is not attached yet;
   - the object exists on the disk;
   - its real size is within the limit (a presigned PUT cannot cap it);
   - its first bytes are a real JPG, PNG, WebP or MP4 (the client's `Content-Type` is not trusted).

   A failed check gives 422 `media.invalid_upload` with the reason of each id under `errors.uploads` (`unknown`, `attached`, `missing`, `too_large`, `wrong_format`). A stored file that fails is deleted. Another user's file and a file already in use are never touched.

4. Attaching marks the upload used (`attached_at`, `ad_id` or `ad_revision_id`).

## Cleanup

`php artisan ads:clean-media`, scheduled daily at 00:00 (see `commendfile.md`):

- deletes uploads nobody attached after 24 hours;
- deletes files of rejected, cancelled or superseded revisions 7 days after the decision.

Every delete goes through one reference check (`MediaUploadRepository::isReferenced`): a file used by the live ad (`ad_media` row, or attached to the ad) or by an open revision is never deleted. The UI tells the user about the 24-hour and 7-day rules.

## Storage

`MEDIA_USE_R2=false` (the default) keeps the `media` disk on this server. Laravel serves `PUT /storage/{path}` with a signed URL for it (`serve` is on for the `media` disk in `config/filesystems.php`; the `local` disk is not served because both would answer at `/storage`). The whole flow (URL, real PUT, verify, cleanup) is tested on this disk.

R2 is not set up yet. To switch (ADR 0012), set in `.env`:

```
MEDIA_USE_R2=true
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_ENDPOINT=https://<account>.r2.cloudflarestorage.com
R2_BUCKET=
R2_PRIVATE_BUCKET=
R2_PUBLIC_URL=
```

and allow `PUT` from the web origin in the bucket's CORS rules (allowed headers: the ones returned in `headers`, for example `Content-Type`). `Storage::temporaryUploadUrl` then returns an S3 presigned URL with the content type signed.

## Errors

| Code | Status | When |
|---|---|---|
| `validation.failed` | 422 | Too many files, a file over the size limit, a format not allowed, unknown category or field. |
| `catalog.category_not_postable` | 422 | The category is not a leaf subcategory. |
| `media.invalid_upload` | 422 | An upload failed the server check (step 3). |
| `http.too_many_requests` | 429 | More than 20 upload requests in a minute. |

## Tests

TC-E3-01-08 to TC-E3-01-14: `tests/Feature/Ads/PresignedUploadsTest.php`, `tests/Integration/Ads/MediaUploadVerificationTest.php`, `tests/Integration/Ads/CleanMediaTest.php`, `tests/Unit/Catalog/MediaRulesTest.php`.
