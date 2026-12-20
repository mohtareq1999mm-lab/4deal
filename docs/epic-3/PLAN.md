# Epic 3 (Ads and moderation): Plan

Status: **waiting for confirmation**. No code or dependency changes until the user says to start.

How to build it, stage by stage: `docs/epic-3/IMPLEMENTATION.md`. Task list and links: `docs/epic-3/tasks.md`. Story specs: `docs/epic-3/E3-NN-*.md`.

Source: [Epic 3: Ads and moderation](https://app.clickup.com/t/123nktk116y) in ClickUp (10 stories, 35 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-3/` on 2026-12-08 and unchanged on 2026-12-13. Neighbour story read for its edge: E7-06 (ad card). Decisions D1 to D45 were settled with the user in a grilling session on 2026-12-13 and 2026-12-14 (questions Q1 to Q30 and five open points). The free allowance model changed during the session: E3-03, E3-04 and E3-05 no longer match ClickUp word for word, and each spec lists the criteria as decided.

The Epic 2 hand-over (`docs/epic-2/IMPLEMENTATION.md`, section "Hand-over", and `docs/epic-2/tasks.md`) is part of this plan: D40 lists its cases and requirements with the story that owns each.

## What we build

Users post ads, the Admin approves them, and visitors see only approved content.

- An ad form built from the category's fields, with media, an area and contact numbers (E3-01).
- A review queue for new ads, edits, replacements and corrections (E3-02).
- A free allowance of fixed ad slots, publication for a set number of days, expiry and renewal (E3-03).
- Edits that wait for approval while the approved version stays live, and replacement of an ad (E3-04).
- Pause and resume, and deletion of ads that were never approved (E3-05).
- Resubmission of a rejected ad (E3-06).
- Admin moves of one ad or a batch of ads to another category (E3-07).
- Admin suspension with "correction allowed" or "final", and reinstatement (E3-08).
- Contact numbers only for signed-in users, with recorded contact events (E3-09).
- A readable ad address `/ads/{id}-{slug}` (E3-10).
- Direct media uploads to R2 (or the local disk) through presigned URLs, with server checks and cleanup.

Subscriptions, paid ads and in-app notifications are not in this epic.

## Decisions and why

### Structure

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Module (D1) | One new module `Ads` (ads, field values, media, revisions, uploads, contact events, move batches), built the same way as `Catalog`: Controller, FormRequest, Service, Repository, Model (ADR 0001). | One owner for the ad and its life cycle. | One module per story; ads inside Catalog. |
| Permissions (D2) | Three permissions in `modules/Ads/Enums/Permission.php`: `ads.review` (review queue, Admin ad list and view, approve, reject), `ads.move` (single and batch move), `ads.suspend` (suspend, reinstate). Arabic labels added. `permissions:sync` runs on deploy. | Three separate jobs an Admin role may or may not hold. | One permission per action; one `ads.manage`. |
| Audit (D3) | Every Admin write calls `AuditLogger` inside its transaction: `ad.approved`, `ad.rejected`, `ad.suspended`, `ad.reinstated`, `ad.moved`. Approve and reject entries say what was reviewed (new ad, resubmission, edit, replacement or correction). A batch move writes one `ad.moved` entry per ad. Arabic and English field names added to `lang/{ar,en}/audit.php`. | Epic 1 audit rule. | One entry per batch. |
| Frontend (D4) | Same as Epic 2: each spec has a **Frontend contract** and **UI notes**; Scramble documents every endpoint; after confirmation each FE and UI sub-task in ClickUp gets the rules and a link to its contract. | The frontend is a separate repo. | |

### Free allowance (slots)

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Free only (D5) | Epic 3 builds the free allowance only. Each ad has a `source` column; Epic 3 writes only `free`. The choice "free or subscription" (E3-01 criterion 3) is added by the packages epic. | No subscription code exists yet. | Building a fake subscription source. |
| Settings (D6) | New public settings: `free_ad_slots` (int, default 2, range 0 to 100), `free_ad_duration_days` (int, default 10, range 1 to 365), `free_allowance_renews_monthly` (bool, default true). Changed defaults: `default_max_images_per_ad` 10 to 4; `default_max_videos_per_ad` 1 to 0, range 1-10 becomes 0-10. All Admin-editable through the existing settings endpoint; each is registered once. A duration change applies to new publications only (first approval and renewal); ads already published keep their `expires_at`. The comment in `SettingsRegistry` that says the free allowance is registered in the packages epic is corrected. | User answers Q3, Q18. Media limits per package come with the packages epic. | |
| Slot model (D7) | The free allowance is a fixed number of slots, not a number of new ads per month. A user holds a slot with every ad that is not deleted and not rejected, with one exception: a "final" suspended ad stops holding its slot one month after its `published_at` (`BusinessTime::monthlyCycle(published_at, 1)`), and only while `free_allowance_renews_monthly` is on. The number of held slots is computed by a query over the ads table; no job frees slots. | User answers Q5, Q7c, Q25. Computing avoids a counter that can drift. | A per-month counter from `activated_at` (old E3-03 wording); a slot counter column. |
| Taking a slot (D8) | Creating an ad and resubmitting a rejected ad take a slot. Both check the free slots inside a transaction that first locks the user row (`lockForUpdate`), so two parallel submits cannot pass the limit. No free slot gives 409 `ads.no_free_slot`. Edits, replacements, corrections, renewals and Admin moves never take a slot. | User answers Q5, Q27. | Counting without a lock. |
| Freeing a slot (D9) | A slot is freed only by: rejection of an ad that was never approved; deletion of an ad that was never approved; the final-suspension rule in D7. A slot is never freed twice, because "held" is computed from the ad's current state. Expiry, pause, suspension "correction allowed" and Admin moves never free a slot. Lowering `free_ad_slots` never changes existing ads: the user cannot submit until under the new limit, but can still renew. | User answers Q5b, Q24. | Returning the slot on expiry. |
| Publication date (D10) | `published_at` is set only by the first approval and by a renewal. An approved edit, an approved replacement, an approved correction, an Admin move and a reinstatement never change it. A replacement inherits `published_at` (and `expires_at`) from the ad it replaces, so replacing cannot be used to publish early. `published_at` not null means the ad was approved at least once. | User answers Q22, Q28, open point 2. | Resetting on every approval. |
| Expiry (D11) | At each publication, `expires_at` = end of the Cairo day (`BusinessTime::endOfDay`) of `published_at` plus `free_ad_duration_days`. Pausing and suspension do not stop the clock (E3-05 criterion 2, Q7). A daily scheduled command `ads:expire` moves `live` and `paused` ads whose `expires_at` has passed to `expired`. A suspended ad stays suspended; its expiry is applied when it is reinstated or a correction is approved. Public reads also treat a live ad with a passed `expires_at` as not public, so a late job hides nothing too late (E1-08). | User answer Q10. The Epic 2 hand-over gave expiry to E4-08; E4-08 now only extends this command. | Waiting for E4-08. |
| Renew (D12) | The owner presses "Renew" on an `expired` ad. Allowed when: `free_allowance_renews_monthly` is on (else 409 `ads.renewal_disabled`, UI says a package is needed); now is on or after `renewable_at` = `BusinessTime::monthlyCycle(published_at, 1)` (else 409 `ads.renew_not_yet` with the date); the ad has no open revision (else 409 `ads.revision_pending`); the category accepts new ads (`CategoryPostingRules::assertCanReceiveNewAd`, 422 `catalog.category_not_postable`); no required field is missing and the gallery is within its limits (422 `ads.needs_edit` with the missing field ids). Then the ad goes live with no review: `published_at` = now and a new `expires_at` from the current duration. A changed ad is edited first (reviewed, stays expired), then renewed. There is no combined "edit and renew" action. | User answers Q22, Q26, Q28, open points 1 and 5. | Automatic return of expired ads; a review for every renewal. |
| `renewable_at` (D13) | The owner's ad response carries `renewable_at`: the date from D12 when the ad is expired and renewal is on, else `null`. | User answer Q26. The UI shows "You can renew on ...". | A disabled button with no reason. |
| Deletion (D14) | The owner can delete only an ad that was never approved (`published_at` is null): pending or rejected. Any other ad gives 409 `ads.delete_not_allowed`, and the UI says clearly that a published ad can only be edited or paused. Deletion is a soft delete (`deleted_at`). A free ad is never deleted automatically. | User answers Q5, Q5b. Replaces E3-05 criteria 3 to 5. | Deleting published ads. |
| Purge (D15) | A daily command `ads:purge` permanently removes ads soft-deleted more than one month ago: the ad, its field values, revisions, contact events, media rows and files. After commit it fires `Modules\Ads\Events\AdPurged($adId)`. Epic 9 listens and removes the ad's reviews; Epic 3 knows nothing about reviews (Epic 9: docs/epic-9/PLAN.md D11). Soft-deleted ads include ads deleted by their owner and ads replaced by a replacement (D20). | User answer Q19. | Purging inside the request. |

### Edits, replacements and resubmissions

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Where data lives (D16) | An ad that was never approved keeps its proposed data on the ad itself (it is not public). An ad that was approved at least once keeps only approved data on the ad, its `ad_field_values` rows and its media; every change waits in an `ad_revisions` row. So the typed value rows (and later the search index) only ever hold approved content. | E3-04 criterion 2; E7 filters must see approved content only. User answer Q6. | Two full copies of the ad. |
| Revision (D17) | `ad_revisions`: ad, `type` (`edit`, `replace`, `correction`), `status` (`open`, `approved`, `rejected`, `cancelled`, `superseded`), `payload` JSON (title, description, price, area, contact numbers and flags, values keyed by category field id, gallery and media upload references; for `replace` also `category_id`), `category_id` at submission (for the Admin view), reason, submitted and decided times, deciding Admin. One open revision per ad: a new submission supersedes the open one. | E3-04 criterion 5 ("as often as needed"). | Many open revisions. |
| Edit (D18) | An edit never changes the category. Editing a never-approved pending ad changes it in place and keeps its place in the queue. Editing a published ad (`live`, `paused` or `expired`) creates an `edit` revision; the ad's status does not change; visitors keep seeing the approved version. An edit uses no slot and does not restart the duration. Editing validates against the ad's current category (fields, required, gallery limits). | E3-04 criteria 1 to 5. User answers Q6, Q29. | |
| Approving an edit (D19) | Approval applies the common fields (title, description, price, area, contact numbers and flags, gallery and media) and the values of fields that are in the ad's current form; values keyed by a field id that is no longer in the form are ignored (the same filter as `CategoryFieldValidator::rules` through `validated()`). It never writes `category_id`. A rejected edit keeps the approved version live. | User answers Q29, Q30. | Restoring the category held at submission. |
| Replace (D20) | The owner may replace a published ad completely, including its category. A replacement is a `replace` revision, reviewed like an edit; until approval the old ad stays as it is. On approval a new ad is created in the same slot: new id and slug, status taken from the old ad (`live` or `paused`, or `expired` when the inherited date has passed), `published_at` and `expires_at` inherited (D10). The old ad is soft-deleted with `replaced_by_id` and purged after one month (D15); its links answer 404. Reviews, views and contact counts do not carry over. The target category must accept new ads (`assertCanReceiveNewAd`). | User answers Q5, Q21, Q28. | Changing the category of the same ad. |
| Resubmit (D21) | The owner edits a rejected ad that was never approved and sends it again: it returns to `pending` and takes a slot again (D8). A rejected edit, replacement or correction of a published ad is resubmitted as a new revision. | E3-06. User answer Q27. | |
| Open revision on events (D22) | Suspension cancels the open revision (its files fall under the 7-day cleanup). Expiry keeps it: approving it applies the content and the ad stays expired until renewed. An Admin move keeps it (D19 decides what applies). | Open points 3, Q29. | Cancelling on every event. |

### Moderation

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Ad states (D23) | One `status` column: `pending`, `live`, `paused`, `rejected`, `expired`, `suspended`. Deletion is `SoftDeletes`, not a status. A pending edit, replacement or correction is a revision, not a status. Every allowed move is listed in one transition table in the Ads service layer and tested; any other move gives 409 `ads.invalid_state`. | User answer Q7. | A status for each pending change. |
| Review queue (D24) | `GET /api/v1/admin/ads/review-queue`: one paginated list of pending ads and open revisions, oldest first. Filters: `type` (`new`, `resubmit`, `edit`, `replace`, `correction`), `category_id` (with descendants), `governorate_id` or `area_id`, submission date range. An edit item shows the proposed data with a diff against the approved version. | E3-02 criterion 1. User answer Q20. | Two lists. |
| Approve and reject (D25) | `POST /api/v1/admin/ads/{ad}/approve` and `/reject` act on what is pending for the ad: the pending ad itself, or its one open revision. Reject needs a `reason` the owner sees. Approving a pending ad checks `assertCanKeepAd` (a pending ad in a hidden category is approved normally, Epic 2 D8), sets `published_at` and `expires_at`, and makes it live. Rejecting a never-approved ad frees its slot (D9). | E3-02 criteria 2 to 4. | |
| Suspension (D26) | The Admin suspends an ad with a reason and a mode: `correction` (correction allowed) or `final`. The ad's status before suspension (`live` or `paused`) is kept in `status_before_suspension`. The open revision is cancelled (D22). With `correction`, the owner may send up to 3 corrections (each a `correction` revision, reviewed, no new slot); the third rejected correction makes the suspension `final`. With `final`, the owner only sees the ad and the reason, and every owner action gives 409 `ads.invalid_state`. | User answers Q7c, Q23. E3-08 criterion 1. | |
| Reinstate (D27) | Only the Admin reinstates (`ads.suspend`). A reinstated ad, and an ad whose correction is approved, returns to `status_before_suspension`, or to `expired` when its `expires_at` has passed. The slot is not returned and there is no compensation for lost days. | User answers Q7, Q23. E3-08 criterion 2. | Extending the expiry. |
| Admin move (D28) | `POST /api/v1/admin/ads/{ad}/move` with `category_id`: inside a transaction that locks the target category row, `assertCanReceiveNewAd(target)`, then the ad's `category_id` changes at once. The ad keeps its status (it stays live), its values (values of fields no longer in the form stay saved and hidden, ADR 0011), its gallery (an over-limit gallery is kept) and its open revision. The owner is emailed and fills new required fields and fixes the gallery at the next edit. One `ad.moved` audit entry; `AdMoved` (ad id, old and new category id) after commit. | E3-07. User answers Q15, Q29, Q30. | Cancelling the open revision. |
| Batch move (D29) | `POST /api/v1/admin/ads/move-batches` with `target_category_id` and either `ad_ids` (a selection) or `source_category_id` (all ads in that category, resolved when the job runs). Creates an `ad_move_batches` row and returns 202 with its id; a queued job moves each ad as in D28 (the target is checked once in the request and again per ad), records failures with the ad id and error code, and sends one summary email per owner. `GET /api/v1/admin/ads/move-batches/{batch}` shows status, totals and failures. | User answer Q15. | Moving in the request; one email per ad. |
| Which ads count (D30) | "All ads in a category" and `CategoryUsage::hasAds` count every ad that is not soft-deleted: pending, live, paused, rejected, expired and suspended. Soft-deleted ads and open revisions do not count; a revision whose proposed category can no longer take ads is refused at approval. | Open point 4; leaf rule (ADR 0010). | Counting only live ads. |

### Ad content, contact and address

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Fixed attributes (D31) | `title` (required, 5 to 120 characters, proposed), `description` (required, up to 5000 characters, proposed), `price` (optional, whole Egyptian pounds, unsigned integer, minimum 1; no currency column). No price means `null`, and the card leaves the price line out (E7-06: "The card shows the price when the ad has one"). | User answer Q12. Epic 2 D27. | Decimals; a currency column. |
| Area (D32) | `area_id` is required and must be a visible area (`LocationRules::assertArea`, 422 `locations.must_be_area`). An existing ad keeps a hidden area. The form preselects the account's area. | Epic 2 D29. | |
| Contact (D33) | Each ad has `phone` and `whatsapp` (nullable, Egyptian mobile numbers normalised with `MobileNumber`) and `show_phone` and `show_whatsapp`. At least one number must be present and shown (422 `ads.contact_required`). The frontend prefills both from the account mobile. | E3-01 criterion 2. User answer Q8. | Numbers from the account only. |
| Contact reveal (D34) | Public ad responses never contain numbers; they carry only `contact.has_phone` and `contact.has_whatsapp`. `POST /api/v1/ads/{ad}/contact` (signed-in users only) returns the shown numbers and records a `reveal` event; `POST /api/v1/ads/{ad}/contact-events` with `type` `whatsapp` or `call` records the press. Events go to `ad_contact_events` (ad, user, type, time). Both endpoints are throttled per user. | E3-09. User answer Q14. | Numbers in the ad response with a hidden flag. |
| Address (D35) | The address is `/ads/{id}-{slug}`. The slug is built from the approved title with Arabic letters kept (`Str::slug($title, '-', null)`, to be checked in S6), cut to 80 characters. `GET /api/v1/ads/{ad}` accepts `{id}` or `{id}-{anything}`, resolves by the number and returns the canonical `path`; the frontend redirects when the address differs. No slug history table. | E3-10. User answer Q13. | Stored slug history. |
| Public ad (D36) | Only a `live` ad with `expires_at` in the future is public. Pending, paused, rejected, expired, suspended and deleted ads answer 404 to visitors. A live ad in a hidden category is public and shows the real category name (Epic 2 D8). **Changed by Epic 7 D14 (2026-12-20):** a live ad in a hidden category (or under a hidden ancestor) or in a hidden area (or governorate) answers 404 to visitors, also for contact reveal. | E3-01 criterion 4, E3-05 criterion 1. | |

### Media

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Presigned uploads (D37) | 1) `POST /api/v1/ads/uploads` with `category_id`, an optional `field_id` (null means the gallery) and `files: [{kind, size, mime}]` checks count, size and format against the limits from `MediaRules::limits()` and returns, per file, an `upload_id`, a presigned PUT URL valid 10 minutes and the headers to send (`Storage::disk('media')->temporaryUploadUrl`, supported by the S3 and local drivers). Each file gets a `media_uploads` row: user, key `uploads/{user_id}/{uuid}.{ext}`, kind, declared size and type, `expires_at`. 2) The frontend PUTs each file. 3) Create, edit, replace and correction send `upload_id`s (and existing media ids to keep). Before the transaction the server checks each upload: it belongs to this user, is not attached, exists on the disk, its real size is within the limit and its first bytes match an allowed format (JPG, PNG, WebP, MP4). A failed check gives 422 `media.invalid_upload` and deletes that file. Attaching marks the upload used. The endpoint is throttled per user. See [Presigned media uploads](#presigned-media-uploads). | User answer Q11. A presigned PUT cannot cap the size and the client sets `Content-Type`, so both are checked after upload. | Multipart uploads through the API. |
| Limits (D38) | Limits come only from `MediaRules::limits()`: the category field's own `max_files` and `max_size_mb`, else the settings. A key-based check sits next to the file-based rules in Catalog. YouTube links are counted in the same `max_files` list, so a limit of 0 blocks links too; a category Video field with its own `max_files` still allows them. Per-package limits come later as a third layer. | User answers Q11, Q17. | Separate link limit. |
| Cleanup (D39) | A daily command `ads:clean-media` deletes unattached uploads older than 24 hours and files of rejected, cancelled or superseded revisions after 7 days. Files dropped by an approved edit are deleted after commit. Every path uses one reference check: a file is deleted only when neither the ad's approved media nor any open revision refers to it; a test proves a live ad's file survives every cleanup. The UI tells the user about the 24-hour and 7-day rules. | User answer Q11. | Deleting on rejection at once. |

### Notifications, events and hand-over

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Owner emails (D40) | Queued mails in the owner's locale, using `emails.layout`: approved, rejected (with reason), suspended (with reason and mode), reinstated, moved (single move), batch move summary (one per owner per batch). Every user has an email (registration and Google sign-in require one), so no fallback is needed. No in-app notices in Epic 3. | User answer Q9. E3-02 criterion 3, E3-07 criterion 3, E3-08 criterion 1. | In-app notices now. |
| Domain events (D41) | After commit: `AdApproved`, `AdRejected`, `AdSuspended`, `AdReinstated`, `AdMoved`, `AdExpired`, `AdPurged`. A later epic can add in-app notices or reindexing by listening. | User answer Q9. | |
| Category usage (D42) | `Modules\Ads\Support\AdCategoryUsage` replaces `NoCategoryUsage` through the Ads provider, counting ads as in D30. Every rule that uses it (Epic 2 D5, D7, D9) is tested again with real ads (TC-E2-01-33). | Epic 2 D6. | |
| Location usage (D43) | Locations asks every adapter tagged `location.usage` (`AnyLocationUsage`): Identity tags `UserLocationUsage`, Ads tags `AdLocationUsage` (built in #42, architecture finding 2). A location used by an ad that is not soft-deleted counts as used (`AdRepository::existsInLocation`). | Epic 2 hand-over. | Rebinding `LocationUsage`; Identity calling Ads. |
| Posting checks (D44) | Inside the write transaction with the category row locked: `assertCanReceiveNewAd` for a new ad, a replacement, an Admin move and a renewal; `assertCanKeepAd` for edits, corrections, pause, resume, resubmission and approval of an existing ad in its category. Values through `CategoryFieldValidator::rules` and `missingRequired`; the gallery through the key-based gallery check (D38). | Epic 2 hand-over. | |
| Hand-over (D45) | Packages epic: the `subscription` source, choosing free or subscription at submission, per-package media limits, and deleting package ads 7 days after a subscription ends without renewal (with a notice). Epic 7: choose the date behind the "New" badge (proposal: `published_at`, so a renewed ad is new again), reindex on `AdMoved`, `AdExpired`, `AdPurged`, status changes and `CategorySubtreeMoved`. Epic 9: listen to `AdPurged` and remove the ad's reviews without changing the stored stars. | User notes. | |
| Resume of an expired ad (D46) | `AdLifecycleService::resume` refuses a paused ad whose `expires_at` is past with 409 `ads.invalid_state`; the owner renews it instead (D12, D13). Not in the spec; kept so a resumed ad is never live past its date before the expiry job runs. | Code review of #41. | Resuming an expired ad to live. |

## Key decisions explained

These three decisions are hard to reverse and surprising without context. They are explained here instead of in separate ADR files (user decision, 2026-12-14).

### Free allowance slots

Status: accepted (Epic 3 grilling, 2026-12-14). Decisions D5 to D15.

**Context.** E3-03 first described the free allowance as N new ads per monthly cycle counted from the account's activation (E1-01 criterion 9, E1-08 criterion 6). That model lets an owner post new ads every month without limit over time, needs a cycle counter per account, and does not say what happens to expired ads. The user replaced it during the Epic 3 grilling.

**Decision.**
- The free allowance is a fixed number of slots, the setting `free_ad_slots` (default 2; named `free_ads_per_cycle` during the grilling, see open item 1). Submitting an ad takes a slot.
- A slot is held by every ad that is not deleted and not rejected. It is freed only by a rejection or by the owner deleting an ad that was never approved. A slot is never freed twice.
- An owner can never delete an ad that was ever approved. Expired ads keep their slot and are never deleted automatically.
- Each ad has `published_at`, set only by its first approval and by a renewal. `expires_at` is the end of the Cairo day of `published_at` plus `free_ad_duration_days` (default 10), read at publication time. An edit, a replacement, an Admin move and a reinstatement never change `published_at`. A replacement inherits both dates.
- An expired ad can be renewed from `BusinessTime::monthlyCycle(published_at, 1)` (shown as `renewable_at`), and only while `free_allowance_renews_monthly` is on.
- A "final" suspension stops holding its slot one month after `published_at`, and never while renewal is off, so a suspended owner is never better off than a normal one.
- Slot holding is a query over the ad's own columns. No job frees slots.
- The ad keeps a `source` column (`free` now; the packages epic adds `subscription`).

**Consequences.**
- There is no account-wide cycle. `users.activated_at` no longer drives the allowance.
- Lowering `free_ad_slots` never touches existing ads; it only blocks new submissions until the owner is under the limit.
- A new slot check must lock the owner's row inside the submit transaction, so parallel submits cannot exceed the limit.

**Rejected.**
- N new ads per account cycle from `activated_at`: unlimited ads over time, and expired ads pile up.
- Freeing a slot on expiry or on deletion of a published ad: lets an owner cycle ads to stay always new.

### Revisions and replacement

Status: accepted (Epic 3 grilling, 2026-12-14). Decisions D16 to D22.

**Context.** E3-04 requires every edit of a reviewed ad to be approved before visitors see it, while the last approved version stays visible. E7-03 filters read typed value rows (ADR 0011), so those rows must hold only approved data. The owner may also want to turn an ad into a completely different one, but reviews, views and contact counts must not carry over to it. The Admin can move an ad to another category at any time (E3-07).

**Decision.**
- An edit creates an `ad_revisions` row holding the proposed title, description, price, area, contact settings, gallery and field values as JSON, plus the category id at submission for the reviewer only. An ad has at most one open revision; a new submission replaces it.
- Approving a revision copies the common fields and the gallery onto the ad, and writes only the values of fields that are in the ad's current form. It never changes the ad's category. Other values are ignored.
- Rejecting a revision keeps the live version and stores the reason.
- A suspension cancels the open revision. Expiry and an Admin move keep it.
- Replace is a separate action, held as a `replace` revision of the old ad and reviewed. On approval it creates a new ad, with a new id and slug, in the same slot, holding the old ad's `published_at` and `expires_at`. The old ad is soft-deleted and purged after one month (`AdPurged`), so its reviews and counts go with it.

**Consequences.**
- The ad's category changes only through an Admin move or a replacement.
- After a move, the new category's required fields and gallery limits apply at the owner's next edit; the ad stays live until then.
- Links to a replaced ad stop working once the old ad is deleted.

**Rejected.**
- Two full copies of the ad and its value rows: doubles every query and filter.
- Letting an edit change the category: an Admin move between submission and approval would be silently undone.
- Replace as an edit of the same row with counters reset: reviews keyed by the ad id would carry over.

### Presigned media uploads

Status: accepted (Epic 3 grilling, 2026-12-14). Decisions D37 to D39.

**Context.** Ads carry images and possibly video (E2-04, ADR 0011, ADR 0012). Sending large files through the API server costs bandwidth and request time. Epic 2's `MediaRules::rules()` validates an `UploadedFile` in the request, which a direct upload never reaches.

**Decision.**
- `POST /api/v1/ads/uploads` (signed-in, throttled per user) takes the category and the list of planned files (kind, size, type). It checks them against `MediaRules::limits()` and returns one presigned PUT URL per file, valid for 10 minutes, from `Storage::temporaryUploadUrl` on the `media` disk (R2, or the local disk when `MEDIA_USE_R2=false`). Each file gets a `media_uploads` row with the user, key `uploads/{user}/{uuid}.{ext}`, kind and expiry.
- Create, edit, replace and resubmit send upload ids and the ids of media they keep. Before the transaction, the server checks each upload: it belongs to this user and is not attached, the object exists, its real size is within the limit, and its first bytes match an allowed format. A failure gives 422 and deletes that object.
- A limit of 0 files also blocks YouTube links, which count in the same list.
- A daily job deletes unattached uploads after 24 hours and files of rejected revisions after 7 days. One reference check guards every deletion: a file used by the live ad or by an open revision is never deleted.

**Consequences.**
- `MediaRules::limits()` stays the one source of limits; a key-based check is added next to it in Catalog.
- A presigned PUT cannot cap the size, so an oversized object lands in storage and is deleted at verification.
- The PUT to storage is not part of our API, so Scalar cannot try it; the flow is described in the endpoint docblock and `docs/epic-3/api/media.md`.

**Rejected.**
- Multipart upload through the API: simpler, but every byte passes through the server.
- Trusting the client's `Content-Type`: it can be forged; the first bytes are checked instead.

## Epic 2 cases owned here

| Owning story | Cases and requirements |
|---|---|
| E3-02 | TC-E2-01-30 a pending ad in a category hidden after submission is approved and goes live. |
| E3-03 | TC-E2-01-31 renewing an expired ad in a hidden category is refused (`assertCanReceiveNewAd`); TC-E2-01-29 ads under a hidden category expire on their normal date (expiry is built here, D11). |
| E3-04 | TC-E2-01-31 the owner edits in a hidden category; TC-E2-04-11 after a move all images are kept and reduced at the next edit; TC-E2-06-07 add, remove and rename a field while ads are live; TC-E2-06-08 and TC-E2-06-12 new required fields and old values after a move are handled at the next edit. |
| E3-05, E3-06 | TC-E2-01-31 pause, resume and resubmit in a hidden category; TC-E2-01-32 the ad page shows the real name of a hidden category (changed by Epic 7 D14: now 404 to visitors; the test is rewritten in Epic 7). |
| E3-07 | TC-E2-01-33 the leaf and move rules hold against real ads with the real `CategoryUsage`; TC-E2-06-12. |
| E3-01 | TC-E2-07-10 filter ads by location (manual, with the Epic 7 filters). Extend `UserLocationUsage` (D43). |

## Domain terms

See `GLOSSARY.md`: Ad, Slot, Publication, Revision, Replace, Renew, Suspension (correction allowed, final), Monthly cycle (reworded), plus the Epic 2 terms. The three hardest decisions are explained in [Key decisions explained](#key-decisions-explained).

## File architecture

```
modules/Ads/
  AdsServiceProvider.php  routes.php  config/ads.php
  Enums/Permission.php  Enums/AdStatus.php  Enums/RevisionType.php  Enums/RevisionStatus.php
  Events/AdApproved.php ... AdPurged.php
  Models/Ad.php  AdFieldValue.php  AdMedia.php  AdRevision.php  MediaUpload.php  AdContactEvent.php  AdMoveBatch.php
  Repositories/(interfaces + Eloquent...)
  Services/AdService.php (create, edit, replace, resubmit, pause, resume, delete, renew)
           AdTransitions.php  AllowanceService.php  ReviewService.php  SuspensionService.php
           AdMoveService.php  MediaUploadService.php  ContactService.php  AdSlug.php
  Jobs/MoveAdBatch.php
  Console/ExpireAds.php  PurgeDeletedAds.php  CleanAdMedia.php
  Mail/ (approved, rejected, suspended, reinstated, moved, batch summary)
  Support/AdCategoryUsage.php
  Http/ (controllers, Requests/, Resources/)
  Database/{Migrations,Factories,Seeders}/
  lang/{ar,en}/
modules/Catalog/    MediaRules key-based check next to the file rules
modules/Identity/   UserLocationUsage gains the ad check
modules/Settings/   free_ad_slots, free_ad_duration_days, free_allowance_renews_monthly; media defaults 4 and 0
```

Service names are a starting point for the architecture pass (`codebase-design`) before tickets are built.

## Build order

See `IMPLEMENTATION.md`: S0 confirm, S1 docs (done with this plan), S2 Ads module and tables, S3 presigned media, S4 create an ad and slots, S5 review queue, S6 public ad, address and contact, S7 edits, revisions, replacement and resubmission, S8 pause, resume, delete, expiry, renew and purge, S9 suspension, S10 Admin moves, S11 epic close.

## How we check it

- All 5 suites pass on MySQL, PHPStan reports 0 errors, Pint is clean.
- `php artisan route:list --path=api` shows the Ads routes.
- `AdminRoutesPermissionTest` passes for every new Admin route.
- `/docs/api.json` lists every new endpoint; `ApiDocumentationTest` passes.
- The state transition table has one test per allowed move and one per refused move.

## Accepted risks

- Uploaded files sit on the public `media` disk under an unguessable key before review and before attachment; anyone with the exact URL can read them for up to 24 hours (unattached) or 7 days (rejected revisions).
- A presigned PUT cannot cap the size, so an oversized file reaches R2 and is deleted by the check or the cleanup.

## Open items

1. Setting name: the grilling used `free_ads_per_cycle`; under the slot model there is no cycle, so this plan names it `free_ad_slots`. Confirm.
2. Title and description lengths in D31 are proposals; confirm.
3. ClickUp E3-03, E3-04 and E3-05 must be rewritten to the slot model (after confirmation).
4. Check in S3 that the local `media` disk supports `temporaryUploadUrl` with `MEDIA_USE_R2=false`.

## Architecture pass (2026-12-14)

Read-only review of the code Epic 3 builds on (Catalog posting rules, field validator, media rules, usage contracts, `LocationRules`, `UserLocationUsage`, `BusinessTime`, the layering test) against this plan. Findings in order of impact.

1. **Media fields still expect uploaded files (required before #43).** `MediaFieldType::valueRules` and `MediaRules::rules()`/`forGallery()` return `file`, `mimetypes` and `max:KB` rules, so `CategoryFieldValidator::rules()` and `galleryRules()` will refuse the upload ids that D37 sends. Change: Catalog keeps `MediaRules::limits()` as the one source of limits and its rule methods return id-list rules (`array`, `max:max_files`, each item an integer upload id or, where the mode allows, a YouTube link). The storage checks (owner, unattached, exists, size, magic bytes) live in Ads, which owns `media_uploads`. Update the Epic 2 unit tests that assert file rules.
2. **Location usage is one binding that Identity must chain (required before #42).** `LocationUsage` has one adapter; Identity overrides it in `boot()` and D43 asks Identity to call an Ads repository. That makes Identity depend on Ads, the wrong way, and relies on provider order. Change: Locations asks every adapter tagged `location.usage` (used if any says used); Identity tags `UserLocationUsage`, Ads tags a new `AdLocationUsage`. Replaces the "extend, do not rebind" rule in D43 and the binding guard test in `LocationsEndpointTest` (line 160) with a test that both adapters are asked.
3. **Posting rules leave the lock to the caller (required before #44).** `CategoryPostingRules` takes a `Category` and its docblock tells Epic 3 to lock the row first, so every Ads call site must know about `CategoryRepository::findForUpdate`. Change: `assertCanReceiveNewAd(int $categoryId): Category` and `assertCanKeepAd(int $categoryId): Category` load the row with a lock themselves (inside the caller's transaction) and return it. Ads never touches Catalog repositories. Epic 2 callers and tests adjust to the id form.
4. **One ad-input validator (required before #44, reused by #47, #48, #49).** Create, edit, replace, resubmit, correction and the renew validity check all need the same checks: leaf category, field values (`rules`, `missingRequired`), gallery and media ids, area (`LocationRules::assertArea`), price, contact rule. Change: one Ads module, `AdInput` (FormRequest rules plus one `validateFor(Category, array): array` that returns the clean values), used by every path, so D19 and D44 live in one place.
5. **Slot rules in one place (required before #44).** D7 to D9, D12, D13 and D26 (final suspension, renewal off) all read the same "holds a slot" predicate. Change: one `AllowanceService` interface: `freeSlots(User)`, `takeSlot(User)` (asserts inside the caller's transaction with the user row locked), `renewableAt(Ad)`; the held-slot predicate is one repository scope used by the submit check, the owner allowance endpoint and the owner list. No seam for subscriptions yet: one adapter only; the packages epic adds it.
6. **File reference check needs a queryable shape (required before #43).** D39 forbids deleting a file used by the live ad or an open revision. If revisions hold file paths inside JSON, the check scans JSON. Change: revisions and `ad_media` reference `media_uploads` ids, and `media_uploads` records which ad or revision uses the file; one repository method `isReferenced(uploadId)` (indexed) guards every delete (approved edit, rejected revision cleanup, purge, unattached cleanup).
7. **State moves as an enum, not a service table (optional, #42).** D23 puts the transition table in the service layer. Change: an `AdStatus` enum with `canMoveTo(AdStatus): bool` and one `assertCanMoveTo`; services, factories and tests share it, and the unit test is a plain table test.
8. **Category usage binding guard (optional, #42).** `AdCategoryUsage` replaces `NoCategoryUsage` by binding in the Ads provider, which only works if Ads registers after Catalog. Change: bind in `AdsServiceProvider::register()` and add one test that `CategoryUsage` resolves to `AdCategoryUsage` (as Epic 2 did for locations).
9. **Layering test does not scan jobs and commands (optional, #42).** `ControllerLayeringTest` checks `Http` and `Services` only; `ads:expire`, `ads:purge`, `ads:clean-media` and `MoveAdBatch` could query models directly. Change: extend the scan to `modules/*/Console` and `modules/*/Jobs`; they call services.
10. **`monthlyCycle` names activation (optional, #48).** `BusinessTime::monthlyCycle(CarbonInterface $activatedAt, int $cycles)` is reused for `renewable_at` from `published_at`. Change: rename the parameter to `$from` and fix the docblock; no new method.
