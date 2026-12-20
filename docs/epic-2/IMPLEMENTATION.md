# Epic 2: Implementation runbook

This file tells an agent how to build Epic 2. `PLAN.md` explains what was decided and why (D1 to D33). This file says what to build, in what order, and how to prove each stage is done.

## How to use this file

1. Read `docs/agent/PROJECT_LOG.md`, then `docs/epic-2/PLAN.md`, then this file.
2. Find the first stage whose box is not ticked (`[ ]`).
3. Read the stage's spec in `docs/epic-2/E2-NN-*.md`.
4. Build only that stage, test first, in the right suite folder.
5. Run the done checks, tick the box (`[x]`) and append an entry to `PROJECT_LOG.md`.
6. Commit on branch `epic-2` with the attribution line. Push only when the user asks. Flow: `epic-2`, then `dev`, then `main` after the team checks it.
7. Stop and report. One stage per approval. Do not start S2 or later until the user says to start implementation.

## Rules for every stage

All rules of `docs/epic-1/IMPLEMENTATION.md` ("Rules for every stage") apply: PHP 8.4 binary, modules and namespaces, layering (ADR 0001), FormRequest and Resource, envelopes and error codes in `ErrorCode`, Arabic and English messages, UTC dates, failover cache, five suites with case ids in test names, done checks. Also:

- **Docs before code:** use Boost `search-docs` (or the installed package source if Boost is down) before using a package or Laravel API: filesystem S3 driver, translatable, `Storage::fake`, validation rules for files.
- **Files:** code names only the `media` or `private` disk. Tests use `Storage::fake('media')` / `Storage::fake('private')`.
- **"Has ads" and "location used by ads":** only through `CategoryUsage` and `LocationUsage`. Tests bind fakes.
- **Cache:** the category tree and the location tree are read through `CategoryTree` / `LocationTree` (failover cache). Every write clears its key after commit (`DB::afterCommit`).
- **Audit:** every Admin write calls `AuditLogger` inside the transaction. Add Arabic field names to `lang/ar/audit.php` (and `lang/en`).
- **Permissions:** new cases in `modules/<Module>/Enums/Permission.php` with Arabic labels; `AdminRoutesPermissionTest` must pass.
- **Commands:** when a stage adds a command, seeder or env key, update `commendfile.md` and `.env.example`.

## Stage to story map

| Stage | Story |
|---|---|
| S0, S1 | Setup |
| S2 | Storage (E11-03 groundwork, E2-01 image) |
| S3 | E2-02 (table and classes) |
| S4 | E2-01 |
| S5 | E2-03, E2-06 (field rules) |
| S6 | E2-05 |
| S7 | E2-04 |
| S8 | E2-06, E2-02 (value validation) |
| S9 | E2-07 |
| S10 | Epic close |

## Ticket to stage map

Spec issue: #27. Tickets are its sub-issues with native blocked-by edges. Start frontier: #28, #29, #30.

| Ticket | Stage | Blocked by |
|---|---|---|
| #28 Storage switch | S2 | none |
| #29 Catalog module and field type library | S3 | none |
| #30 Location tree | S9 | none |
| #31 Create and list categories | S4 | #28, #29 |
| #32 Hide, show and remove categories, posting checks | S4 | #31 |
| #33 Move a category subtree | S4 | #31 |
| #34 Category fields and options | S5 | #31, #33 |
| #35 Inheritance and form schema | S6 | #34 |
| #36 Gallery and media fields | S7 | #33, #35 |
| #37 Validators for Epic 3 | S8 | #36 |
| #38 User area | S9 | #30 |
| #39 Epic close | S10 | all |

## Stages

### [x] S0 Confirm the plan
- The user confirms `PLAN.md`.
- Then publish the GitHub spec issue and one ticket per stage S2 to S10 (label `ready-for-agent`, blocked-by edges in stage order), and comment on each FE and UI sub-task in ClickUp with a link to its spec's Frontend contract.
- Done when: PLAN.md says "confirmed", issues exist, comments posted.

### [x] S1 Domain docs and story specs
- GLOSSARY.md terms, ADRs 0010 to 0012, PLAN.md, the 7 specs, tasks.md, this file. Written 2026-12-06 with the plan.

### [x] S2 Storage switch
- Install `league/flysystem-aws-s3-v3` (approved 2026-12-06) with the project composer.
- `config/filesystems.php`: disks `r2` and `r2_private` (driver `s3`, region `auto`, `endpoint` from `R2_ENDPOINT`, `use_path_style_endpoint` true, `url` from `R2_PUBLIC_URL` for the public one), and `media` / `private` chosen by `MEDIA_USE_R2`.
- `.env.example`: `MEDIA_USE_R2=false` and the `R2_*` keys, empty.
- Settings: invoice signature upload uses the `private` disk.
- Tests: Unit or Integration test that `media` and `private` resolve to the right driver for both switch values; the invoice signature test uses `Storage::fake('private')`.
- `commendfile.md`: `php artisan storage:link` and a note on `MEDIA_USE_R2`.

### [x] S3 Catalog module and field types (E2-02)
- Module `Catalog`: provider (registered in `bootstrap/providers.php`), `routes.php`, `config/catalog.php` (`max_depth` null, cache key), `Enums/Permission.php` (`categories.manage`), lang files, `Contracts/CategoryUsage` + `Support/NoCategoryUsage` bound in the provider.
- Migration `field_types` that inserts the 9 keys. Model `FieldType`.
- `FieldTypes/FieldType` interface and the 9 classes, `FieldTypeRegistry`.
- `GET /api/v1/admin/field-types`.
- phpstan.neon: add the Catalog migrations folder.
- Tests: TC-E2-02-01 to 04, 06.

### [x] S4 Category tree (E2-01)
- Migration `categories` (`parent_id` nullable FK restrict, `name` JSON, `image_path`, `position`, `hidden_at`, timestamps; index (`parent_id`, `position`)). Model, factory, repository.
- `CategoryTree` (cached whole tree: ancestors, descendants, depth, subtree height, effective hidden; a `descendantIds` helper is planned for the architecture pass), `CategoryPostingRules` (planned for the architecture pass: `canHoldAds`, `assertCanReceiveNewAd`, `assertCanKeepAd`; today the tree node carries `can_hold_ads`), `CategoryService` (create with image, rename, change image, move, reorder, hide, show, remove).
- Move (D7): one `parent_id` change inside a transaction with a lock on the moved row; checks in this order: own subtree, target has ads, to the top while holding ads, depth with subtree height, label clash (from S5 on; S4 has no fields yet, so the label check is added in S5). One audit entry `category.moved`; cache cleared and `Events/CategorySubtreeMoved` dispatched after commit.
- Hide (D8): sets `hidden_at` on the category only; no ad code is called.
- Admin and public endpoints from the spec, Resources, error codes `catalog.category_has_ads`, `catalog.category_has_children`, `catalog.invalid_parent`, `catalog.max_depth_exceeded`, `catalog.category_not_postable`.
- The system Images field needs `category_fields` (S5), so S4 creates categories without it; S7 adds it to create and to moves to and from the top.
- Tests: TC-E2-01-01 to 23, 25, 26 (TC-E2-01-24 in S5).

### [x] S5 Category fields and options (E2-03, field side of E2-06)
- Migrations `category_fields` (`category_id` FK cascade, `field_type_id` FK restrict, `label` JSON, `placeholder` JSON nullable, `is_required`, `is_filterable`, `is_system`, `position`, `settings` JSON nullable, `hidden_at`) and `category_field_options` (`category_field_id` FK cascade, `name` JSON, `position`, `hidden_at`). Models, factories, repositories.
- `CategoryFieldService`: add, update (type locked), hide, show, reorder; options add, rename, hide, show, reorder; filterable check; settings check by type; unique Arabic label across ancestors and subtree; system field cannot be hidden.
- Endpoints from E2-03, error codes `catalog.field_not_filterable`, `catalog.label_taken`, `catalog.system_field`.
- Add the label clash check to the category move (D7), with `errors.labels`.
- Tests: TC-E2-03-01 to 10, TC-E2-06-01, TC-E2-01-24.

### [x] S6 Inheritance and form schema (E2-05)
- `CategoryFormService::form(Category, bool $includeHidden)`: ancestor fields top down, then own, by position; visible options; language resolution; `can_hold_ads`. Works for hidden categories.
- `GET /api/v1/categories/{category}/form` (404 only for an unknown id); admin fields list shows `inherited_from`.
- Tests: TC-E2-05-01 to 08, TC-E2-03-11.

### [x] S7 Media fields (E2-04)
- Setting `default_max_videos_per_ad` (int, 1, 1 to 10, public).
- `images` and `video` settings checks; system Images field on main categories (created with a main category; kept but ignored when its category stops being main; reused or created when a category becomes main); `gallery` in the form schema from the main category's system field; resolved limits; `MediaRules::forField` and `forGallery`; system fields left out of the label checks.
- Tests: TC-E2-04-01 to 10.

### [x] S8 Validators for Epic 3 (E2-06, E2-02 values)
- Each `FieldType::valueRules()`, `CategoryFieldValidator::rules()`, `missingRequired()` and `galleryRules()` (built in ticket #37).
- Tests with fake value arrays: TC-E2-02-05, TC-E2-06-02 to 06, 09 to 11.

### [x] S9 Locations (E2-07)
- Module `Locations` (provider, routes, permission `locations.manage`, lang), migration `locations`, model, factory, repository, `LocationTree`, `LocationService`, `LocationUsage` + default, `LocationRules::assertArea`.
- Identity: migration `users.area_id` (FK restrict), `PUT /api/v1/me/area`, `area` in `AccountResource`.
- `LocationsSeeder` (27 governorates, sample areas) and `CatalogSeeder` (a sample tree with fields, images from a placeholder file) added to `DatabaseSeeder`.
- Tests: TC-E2-07-01 to 08.

### [x] S10 Epic close
- Scramble: every new endpoint has a summary and `@errors`; `ApiDocumentationTest` passes.
- `commendfile.md` lists the Catalog and Locations seeders, `storage:link`, the R2 switch.
- Run all done checks, re-read every spec, mark manual cases, update `PROJECT_LOG.md` "Current state".
- Hand over the cases marked "Epic 3" and "Epic 7" (PLAN.md D33): list them in the Epic 3 and Epic 7 plans when those are written, with the requirement to replace `NoCategoryUsage` and `LocationUsage`'s default.
- Done when: all suites, PHPStan and Pint pass, and the user has reviewed the branch before merging into `dev`.

## Hand-over

Written at the close of Epic 2 (ticket #39). Case ids are in the seven specs; the stories that own them are in `tasks.md`.

### Cases for later epics (PLAN.md D33)

| Story | Cases to automate with real ads, search or expiry |
|---|---|
| E3-02 | TC-E2-01-30 pending ad in a category hidden after submission is approved and goes live |
| E3-03 | TC-E2-01-31 resubmitting an expired ad in a hidden category is refused (the renewal path) |
| E3-04 | TC-E2-01-31 owner edits and resubmits in a hidden category; TC-E2-04-11 after a move all ad images are kept and the owner reduces them at the next edit; TC-E2-06-08 and TC-E2-06-12 new required fields and the old values after a move are handled at the next edit; TC-E2-06-07 add, remove and rename a field while ads are live |
| E3-05, E3-06 | TC-E2-01-31 owner pauses and resumes in a hidden category; TC-E2-01-32 the ad page shows the real name of a hidden category |
| E3-07 | TC-E2-01-33 D5 and the move rules hold against real ads with the real `CategoryUsage`; TC-E2-06-12 |
| E4-08 | TC-E2-01-29 a live ad in a hidden category expires on its normal date and then disappears |
| E7-01, E7-07 | TC-E2-01-27 live ads under a hidden category are not in search or listings and their URL answers 404 to visitors (changed by Epic 7 D14, 2026-12-20) |
| E7-03 | Filters by field options and ranges; TC-E2-07-10 filter ads by location (manual) |
| E7-04 | TC-E2-01-27 and TC-E2-01-28 the hidden category's own public page returns 404 |
| E7-07 | TC-E2-01-34 after `CategorySubtreeMoved` the ads of the subtree are reindexed with their new ancestor ids |

### Requirements for Epic 3

- Replace `Modules\Catalog\Support\NoCategoryUsage` with a real `CategoryUsage` and re-check every rule that uses it (D5, D7, D9) against real ads.
- Extend `Modules\Identity\Support\UserLocationUsage` (do not rebind `LocationUsage`) so a location with an ad cannot be removed; also keep `LocationRules::assertArea` for the ad's own location.
- Call `CategoryPostingRules::assertCanReceiveNewAd` for a new ad, an Admin move and a renewal, and `assertCanKeepAd` for edits of existing ads, each inside a transaction that locks the category row so a move cannot slip in between.
- Validate values with `CategoryFieldValidator::rules`, `missingRequired` and `galleryRules`.

### Requirements for Epic 7

- Listen to `Modules\Catalog\Events\CategorySubtreeMoved` and reindex the ads of the moved subtree in a queued job.
- Handle the hidden category page: the category's own public page answers 404, and (changed by Epic 7 D14, 2026-12-20) its live ads are not shown to visitors anywhere: not in search, not in parent listings, and their ad page answers 404.

### Manual cases to run before release

- TC-E2-01-15 home page and category lists show the category image.
- TC-E2-02-07 each field type displays correctly on the ad page (Epic 3 frontend).
- TC-E2-04-12 the cover shows on ad cards (Epic 7 frontend).
- TC-E2-07-09 street, building and apartment added as short text fields.
- TC-E2-07-10 filter ads by location (Epic 3).
