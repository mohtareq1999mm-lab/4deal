# Epic 3: Implementation runbook

This file tells an agent how to build Epic 3. `PLAN.md` explains what was decided and why (D1 to D45). This file says what to build, in what order, and how to prove each stage is done.

## How to use this file

1. Read `docs/agent/PROJECT_LOG.md`, then `docs/epic-3/PLAN.md`, then this file.
2. Find the first stage whose box is not ticked (`[ ]`).
3. Read the stage's spec in `docs/epic-3/E3-NN-*.md`.
4. Build only that stage, test first, in the right suite folder.
5. Run the done checks, tick the box (`[x]`) and append an entry to `PROJECT_LOG.md`.
6. Commit on branch `epic-3` with the attribution line. Push only when the user asks. Flow: `epic-3`, then `dev`, then `main` after the team checks it.
7. Stop and report. One stage per approval. Do not start S2 or later until the user says to start implementation.

## Rules for every stage

All rules of `docs/epic-1/IMPLEMENTATION.md` and `docs/epic-2/IMPLEMENTATION.md` ("Rules for every stage") apply. Also:

- **Docs before code:** use Boost `search-docs` before using `temporaryUploadUrl`, soft deletes, queued jobs, mail, scheduling and pruning.
- **Layering:** controllers call one service; services run no query themselves (ADR 0001); repositories hold every query.
- **States:** every status change goes through the one transition table (`AdTransitions`); a refused move is 409 `ads.invalid_state`.
- **Slots:** only `AllowanceService` counts and takes slots, inside a transaction that first locks the user row.
- **Categories:** posting checks and value rules come only from Catalog (`CategoryPostingRules`, `CategoryFieldValidator`, `MediaRules`), called inside the write transaction with the category row locked.
- **Files:** code names only the `media` disk. Tests use `Storage::fake('media')`. No file is deleted without the reference check (D39).
- **After commit:** mails are queued and events dispatched after commit only.
- **Audit:** every Admin write calls `AuditLogger` inside the transaction.
- **Time:** dates come from `BusinessTime` (`endOfDay`, `monthlyCycle`).
- **Commands:** when a stage adds a command, schedule, seeder or env key, update `commendfile.md` and `.env.example`.

## Stage to story map

| Stage | Story |
|---|---|
| S0, S1 | Setup |
| S2 | Groundwork for all stories; E3-07 `CategoryUsage` |
| S3 | E3-01 media (presigned uploads) |
| S4 | E3-01, E3-03 (slots) |
| S5 | E3-02 |
| S6 | E3-09, E3-10 |
| S7 | E3-04, E3-06 |
| S8 | E3-05, E3-03 (expiry, renew) |
| S9 | E3-08 |
| S10 | E3-07 |
| S11 | Epic close |

## Ticket to stage map

Spec issue: TBD. Tickets are its sub-issues with native blocked-by edges.

| Ticket | Stage | Blocked by |
|---|---|---|
| #42 | S2 | none |
| #43 | S3 | S2 |
| #44 | S4 | S2, S3 |
| #45 | S5 | S4 |
| #46 | S6 | S5 |
| #47 | S7 | S5 |
| #48 | S8 | S5 |
| #49 | S9 | S7 |
| #50 | S10 | S5 |
| #51 | S11 | all |

## Stages

### [ ] S0 Confirm the plan
- The user confirms `PLAN.md` (and the open items).
- Then publish the GitHub spec issue and one ticket per stage S2 to S11 (label `ready-for-agent`, blocked-by edges as above), update ClickUp (E3-03, E3-04, E3-05 rewritten; FE and UI sub-tasks get their contract and screens; assignees set).
- Done when: PLAN.md says "confirmed", issues exist, ClickUp updated.

### [ ] S1 Domain docs and story specs
- GLOSSARY.md terms, PLAN.md (with its "Key decisions explained" section), the 10 specs, tasks.md, this file, the Epic 1 notes on the monthly cycle (E1-01 criterion 9, E1-08 criterion 6). Written 2026-12-14 with the plan.

### [x] S2 Ads module and tables
- Module `Ads`: provider (registered in `bootstrap/providers.php`), `routes.php`, `Enums/Permission.php` (`ads.review`, `ads.move`, `ads.suspend`, Arabic labels), lang files, phpstan migrations path.
- Migrations: `ads` (user, category FK restrict, area FK restrict, status, source, title, description, price, phone, whatsapp, show flags, published_at, expires_at, status_before_suspension, suspension_mode, suspension_reason, correction_count, rejection_reason, replaced_by_id, submitted_at, soft deletes, indexes on status, category, area, user), `ad_field_values` (Epic 2 ADR 0011: ad, category field, typed columns, option id), `ad_media` (ad, category field nullable for the gallery, kind, path or link, position, size, mime), `ad_revisions`, `media_uploads`, `ad_contact_events`, `ad_move_batches`. Models, factories (states per status), repositories.
- `AdTransitions` table with a unit test for every allowed and refused move.
- Settings: `free_ad_slots` (2), `free_ad_duration_days` (10), `free_allowance_renews_monthly` (true); `default_max_images_per_ad` default 4; `default_max_videos_per_ad` default 0, range 0 to 10; correct the registry comment; seeders follow.
- `AdCategoryUsage` bound over `NoCategoryUsage`; `UserLocationUsage` extended with the ad check.
- Tests: TC-E3-07-07, TC-E3-07-08, TC-E3-03-01, the transition unit tests, TC-E2-01-33.

### [x] S3 Presigned media (E3-01 media)
- `MediaRules` key-based check (count, size, format) next to the file rules.
- `POST /api/v1/ads/uploads` (throttled), `MediaUploadService` (presigned URL, `media_uploads` row), upload verification (owner, unattached, exists, real size, magic bytes), `media.invalid_upload`.
- `ads:clean-media` daily with the reference check (D39), scheduled; `commendfile.md`.
- Check `temporaryUploadUrl` on the local `media` disk.
- Tests: TC-E3-01-08 to 14.

### [x] S4 Create an ad and slots (E3-01, E3-03)
- `POST /api/v1/ads`; `AllowanceService` (held slots query, take a slot under the user lock); values through `CategoryFieldValidator`; area through `LocationRules::assertArea`; contact rule; price rule; `assertCanReceiveNewAd` under the category lock.
- `GET /api/v1/me/ads`, `GET /api/v1/me/ads/{ad}`, `GET /api/v1/me/allowance`; owner resource with `renewable_at`, reasons and open revision.
- Tests: TC-E3-01-01 to 07, 15, 16; TC-E3-03-02 to 05.

### [x] S5 Review queue (E3-02)
- `GET /api/v1/admin/ads/review-queue` with filters, `GET /api/v1/admin/ads` and `GET /api/v1/admin/ads/{ad}` (with diff), approve and reject for pending ads (revision approval is added in S7).
- Approved and rejected mails, `AdApproved`, `AdRejected`, audit.
- Tests: TC-E3-02-01 to 09, TC-E2-01-30.

### [x] S6 Public ad, address and contact (E3-09, E3-10)
- `GET /api/v1/ads/{ad}` (id or id-slug), `AdSlug`, public resource without numbers.
- `POST /api/v1/ads/{ad}/contact`, `POST /api/v1/ads/{ad}/contact-events`, throttles, `ad_contact_events`.
- Tests: TC-E3-09-01 to 08, TC-E3-10-01 to 05, TC-E2-01-32.

### [x] S7 Edits, revisions, replacement and resubmission (E3-04, E3-06)
- `PUT /api/v1/me/ads/{ad}` (in place for pending; `edit` revision for published; resubmit for rejected never-approved), `POST /api/v1/me/ads/{ad}/replace`.
- Approve and reject revisions in the queue (D19, D20), supersede, media keep-and-add, file deletion after an approved edit.
- Tests: TC-E3-04-01 to 14, TC-E3-06-01 to 05, TC-E2-01-31 (edit), TC-E2-04-11, TC-E2-06-07, 08, 12.

### [x] S8 Pause, resume, delete, expiry, renew and purge (E3-05, E3-03)
- `POST /api/v1/me/ads/{ad}/pause`, `/resume`, `/renew`, `DELETE /api/v1/me/ads/{ad}`.
- `ads:expire` and `ads:purge` daily, scheduled, `AdExpired`, `AdPurged`.
- Tests: TC-E3-05-01 to 10, TC-E3-03-06 to 14, TC-E2-01-29, TC-E2-01-31 (pause, renew).

### [x] S9 Suspension (E3-08)
- `POST /api/v1/admin/ads/{ad}/suspend` (`reason`, `mode`), `/reinstate`; corrections through `PUT /api/v1/me/ads/{ad}` as `correction` revisions; third rejection makes it final; final slot rule.
- Mails, events, audit.
- Tests: TC-E3-08-01 to 11.

### [x] S10 Admin moves (E3-07)
- `POST /api/v1/admin/ads/{ad}/move`, `POST /api/v1/admin/ads/move-batches`, `GET /api/v1/admin/ads/move-batches/{batch}`, `MoveAdBatch` job, summary mail per owner, `AdMoved`, audit per ad.
- Tests: TC-E3-07-01 to 06, 09 to 12, TC-E2-06-12.

### [x] S11 Epic close
- Scramble: every new endpoint has a summary and `@errors`; `ApiDocumentationTest` passes; `docs/epic-3/api/` markdown references, including the presigned upload flow.
- `commendfile.md` lists the three scheduled commands, the settings and `permissions:sync`.
- Sample ads in a seeder (sample data only, outside production).
- Run all done checks, re-read every spec, mark manual cases, update `PROJECT_LOG.md` "Current state", write the hand-over for the packages epic, Epic 7 and Epic 9 (PLAN.md D45).
- Done when: all suites, PHPStan and Pint pass, and the user has reviewed the branch before merging into `dev`.

## Hand-over (S11, PLAN D45)

Epic 3 is closed. Read this before starting the packages epic, Epic 7 or Epic 9.

### Packages epic

- Add the `subscription` value to the ad `source` column (`free` is the only value now). Slot counting (`AllowanceService`) counts every held ad regardless of source today; split free slots from package ads when you add it.
- Let the user choose free or subscription at submission; per-package media limits replace the category limits for package ads.
- Delete package ads 7 days after a subscription ends without renewal, with a notice to the owner. Use `AdPurged` so reviews and files go too.
- New settings: none from Epic 3 beyond `free_ad_slots`, `free_ad_duration_days` and `free_allowance_renews_monthly`. The "package needed" answer when renewal is off already exists (E3-03).

### Epic 7 (listings and search)

- An ad past `expires_at` stays `live` until the next `ads:expire` run (daily at 00:05 Africa/Cairo). Every listing, search and detail query must also filter `expires_at > now()`, not only `status = live`.
- Only the last approved version is public. Read the ad row, never the open revision.
- Choose the date behind the "New" badge. Proposal: `published_at`, so a renewed ad is new again. Edits, replacements, moves and reinstatements never change it.
- Reindex on `AdMoved`, `AdExpired`, `AdPurged`, status changes (approve, pause, resume, suspend, reinstate, renew) and `CategorySubtreeMoved`.
- TC-E2-07-10 (filter ads by location) is a manual case that waits for the Epic 7 filters.
- Ad cards link to `/ads/{id}-{slug}`; an old slug still resolves (D35).

### Epic 9 (reviews)

- Listen to `AdPurged` and remove the ad's reviews. Do not change the stored stars. A replacement ad starts with no reviews or counts.

### Manual test cases

These need a browser or a real device and have no automated test.

| Case | What to check |
|---|---|
| TC-E3-09-08 | Sign-in from the contact button returns the user to the same ad (frontend). |
| TC-E3-10-05 | An old ad address redirects to the new one in the frontend (the API answers the new address, D35). |
| TC-E2-07-10 | Filter ads by location, with the Epic 7 filters. |

### Run on deploy

`php artisan permissions:sync` (adds `ads.review`, `ads.move`, `ads.suspend` and gives them to the super-admin role). The three scheduled commands (`ads:clean-media`, `ads:expire`, `ads:purge`) run from `routes/console.php` on one server; cron must call `schedule:run` every minute. Sample ads: `php artisan db:seed --class="Modules\Ads\Database\Seeders\AdsSeeder"`, never in production.
