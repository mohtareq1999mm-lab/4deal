# Epic 2 (Categories and dynamic fields): Plan

Status: **waiting for confirmation**. No code or dependency changes until the user says to start.

How to build it, stage by stage: `docs/epic-2/IMPLEMENTATION.md`. Task list and links: `docs/epic-2/tasks.md`. Story specs: `docs/epic-2/E2-0N-*.md`.

Source: [Epic 2: Categories and dynamic fields](https://app.clickup.com/t/123nktk116x) in ClickUp (7 stories, 27 sub-tasks, all tagged `confirmed`). Neighbour stories read for their edges: E3-01, E3-04, E3-07, E3-10 (ads), E7-03 (filters), E11-03 (file storage). Decisions D1 to D30 were settled with the user in a grilling session on 2026-12-06 (three rounds). D6, D7, D8, D23 and D25 were revised and D31 to D33 added on 2026-12-06 after the user confirmed the rules for hiding and moving categories (points C and D, answers 3 to 10).

## What we build

The Admin builds the category tree and the fields each category asks for. Every ad form, search filter and ad page is generated from that setup.

- A category tree of any depth, with images, order, hiding, moving and removal (E2-01).
- A library of field types (E2-02).
- Category fields and their options (E2-03).
- Image and video fields with limits per category and defaults from settings (E2-04).
- Inheritance of fields down the tree (E2-05).
- Rules that let fields change without breaking ads (E2-06).
- A location tree, the account's area and the ad's location (E2-07).
- File storage that switches between Cloudflare R2 and the local server.

Ads themselves are Epic 3. This epic gives Epic 3 everything it needs to build the ad form, validate values and refuse bad categories, and tests those parts with fake data.

## Decisions and why

### Structure

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Modules (D1) | Two new modules: `Catalog` (categories, field types, category fields, options) and `Locations` (location tree). Same layering as Epic 1 (ADR 0001): Controller, FormRequest, Service, Repository, Model. | Identity (account area) and Ads (ad location) both use locations, so they are their own module. | One module for everything; one module per story. |
| Frontend (D2) | The frontend is a separate repo (Vercel, Epic 1 D1). Each story spec has a **Frontend contract** (endpoints, JSON examples, error codes, states to show) and **UI notes** (screens and states). Scramble documents every endpoint. After the plan is confirmed, each FE and UI sub-task in ClickUp gets a comment with a link to its contract. | The user asked that FE and UI work be considered in this epic. | FE code in this repo. |

### Category tree

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Depth (D3) | Any depth, as the Admin needs. Stored as `parent_id`. `config('catalog.max_depth')` limits it; `null` (the default) means no limit. A create or move beyond the limit gets 422 `catalog.max_depth_exceeded`. | User decision. ClickUp E2-01 criterion 1 updated on 2026-12-07. | Two fixed levels; a tree package. |
| Where ads go (D4) | Ads go only in a leaf category that has a parent. A main category never holds ads, even with no children. Checked in the backend (`CategoryPostingRules`, D25) and shown to the frontend as `can_hold_ads` on each node (true only for a visible leaf subcategory, the categories a new ad may use). | User rule (ADR 0010). Every ad sits in a subcategory. | Ads in any category. |
| A category with ads (D5) | A category that holds ads cannot get children, cannot be the target of a move and cannot be removed. The Admin must move its ads first (E3-07). Error 409 `catalog.category_has_ads`. Ads are never reassigned automatically. | User rule. Stops ads ending up in a parent. | Allowing children and leaving the ads in place. |
| "Has ads" before ads exist (D6) | `Modules\Catalog\Contracts\CategoryUsage::hasAds(Category): bool`. Epic 2 binds `NoCategoryUsage` (always false) as a temporary implementation. Epic 3 must replace it with the real implementation and verify every rule that uses it (D5, D7, D9) against real ad data. Tests in Epic 2 bind a fake. | Ads do not exist yet; the rule is still enforced and tested. User point F. | Waiting for Epic 3 to write the rule. |
| Move (D7) | The Admin moves a category with its whole subtree: only the moved category's `parent_id` and `position` change (it goes last among the new siblings), so every parent-child link and every descendant position inside the subtree stays as it was. A move to the current parent changes nothing: no audit entry, no cache clear, no event. All moves are serialised by one tree-level lock. A category can move under another category or to the top; a main category can become a subcategory and the reverse. The move is refused when: the target is the category itself or inside its subtree (422 `catalog.invalid_parent`); the target holds ads (409 `catalog.category_has_ads`, D5); the move is to the top and the moved category itself holds ads, because a main category never holds ads (409 `catalog.category_has_ads`); the deepest category of the subtree would pass `max_depth` (422 `catalog.max_depth_exceeded`, depth counted as target depth + 1 + subtree height); a visible field anywhere in the subtree has the same Arabic label as a visible field of the new ancestors (422 `catalog.label_taken`, `errors.labels` lists the clashing labels; system Images fields are not compared, see D23). Ads are never reassigned automatically: the Admin moves them first (E3-07). Ads keep their category. After the move the subtree inherits the new ancestors' fields: values of fields no longer inherited stay saved and hidden from the form; new required fields are asked at the owner's next edit (D25). The database change, the cache clear, one audit entry `category.moved` (old parent, new parent, ids of the moved subtree) and the event `CategorySubtreeMoved` all happen for one move; the cache clear and the event run after commit. | User points D and answers 3 and 5. | Moves only between siblings; automatic reassignment or renaming. |
| Hide (D8) | A hidden category is left out of the public tree, cannot be picked for a new ad, and its own public category page returns 404 (E7-04). Hiding a category hides everything under it (computed, not written to each child). Hiding writes nothing to ads. Ads that exist in a hidden category (live, paused, rejected or pending review at the time it was hidden) are not affected: live ads stay live, visible, searchable and reachable by their direct link and in the listings of visible parent categories, and they expire on their normal date. Pending ads can still be approved and then go live normally. Owners can edit them (keeping their category), pause, resume and resubmit them after a rejection. Renewing or republishing an expired ad in a hidden category is refused, because it would be a new ad there. The ad page shows the real category name even when it is hidden. Search and listings (Epic 3 and Epic 7) must never filter ads out because their category is hidden. The Admin still sees and manages hidden categories. **Changed by Epic 7 D14 (2026-12-20):** an ad in a hidden category, or in a hidden area, is no longer shown to visitors: not in search or listings, and its ad page answers 404. The owner still sees it and its time keeps running. Hiding with live ads under it first warns the Admin with the count (Epic 7 D17). | User point C and answers 7, 8 and 9; changed by the user 2026-12-20. | Hiding the ads too. |
| Remove (D9) | Hard delete, only when the category has no children and no ads. Its fields and options go with it. Error 409 `catalog.category_has_children` or `catalog.category_has_ads`. | E2-01 criterion 4. | Soft delete. |
| Order (D10) | `position` among siblings. One reorder endpoint takes the full list of sibling ids for one parent. | E2-01 "reorder". | Fractional positions. |
| Image (D11) | Required for every category. JPG, PNG or WebP, checked by file content, up to 2 MB, stored as uploaded on the `media` disk under `categories/<uuid>.<ext>`. Replacing it deletes the old file. Changed through its own endpoint (multipart), so the other edits stay JSON. | E2-01 criterion 2. No resizing was asked for. | Resizing with intervention/image. |
| Names (D12) | `spatie/laravel-translatable`, Arabic required (`ArabicRequired` rule), English optional and falls back to Arabic. | Same as Epic 1 legal texts. | |
| Slug | Not in Epic 2. Added in Epic 7 with category pages and the sitemap. | Nothing in Epic 2 uses it. | |
| Browsing a parent (D13) | Showing a parent lists its direct visible subcategories and one paginated list of the live ads of every leaf below it, with no duplicates (hidden leaves were included here until Epic 7 D14 removed ads in hidden categories from visitors). Counts, search, filters and sorting include all descendants. Built in Epic 3 and Epic 7. Epic 2 plans a `CategoryTree::descendantIds(Category)` helper from the cached tree for the architecture pass (not built yet; `CategoryService` walks the subtree itself today), and ADR 0010 records that the search index stores every ancestor id of an ad. | User rule. Recorded now so Epic 3 and 7 do not redesign it. | |

### Fields

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Field types (D14) | Table `field_types` with 9 keys inserted by its migration (reference data, present after `migrate`): `short_text`, `long_text`, `number`, `single_choice`, `multi_choice`, `boolean`, `date`, `images`, `video`. Each key has one PHP class implementing `Modules\Catalog\FieldTypes\FieldType` (validation rules for a value, which settings it accepts, whether it can be filterable, whether it has options). `FieldTypeRegistry` maps key to class. A new type is one migration that inserts its row plus one class. | E2-02: "one table holds input types only", "a new type can be added later without redesigning". Validation cannot live in the database. | An enum only; a table only. |
| Category field (D15) | `category_fields`: category, field type, label (ar required, en optional), placeholder (ar and en, optional), `is_required`, `is_filterable`, `is_system`, `position`, `settings` (JSON, per type), `hidden_at`. | E2-03 criterion 1. | |
| Type is locked (D16) | A field's type never changes after it is created. To change it, the Admin hides the field and adds a new one. The update request refuses `field_type` (422). | Changing the type would make saved values invalid. | |
| What may change (D17) | Label, placeholder, position and filterable: freely. Required: yes, it applies at the owner's next edit. A removed field is hidden (`hidden_at`), never deleted, and can be shown again. | E2-06. | Deleting fields. |
| Options (D18) | `category_field_options`: field, name (ar required, en optional), `position`, `hidden_at`. Only for `single_choice` and `multi_choice`. Options can be added, renamed, reordered and hidden. They belong to one field, so the same type in another category has its own options. | E2-03 criterion 2. Hidden, not deleted, so saved choices stay. | Shared option lists. |
| Per-type settings (D19) | `number`: optional `min`, `max`, `decimals` (0 to 2; unset decimals allows up to 2 places). `short_text`: up to 255 characters. `long_text`: up to 5000. `date`: any date. `images`: `max_files`, `max_size_mb`. `video`: `mode` (`upload`, `link`, `both`), `max_files`, `max_size_mb`. Units go in the label. | User decision. | A unit field. |
| Filterable (D20) | Only `number` (range), `single_choice` and `multi_choice` (option) and `boolean` (value) may be filterable. Any other type marked filterable gets 422 `catalog.field_not_filterable`. | Matches E7-03. | |
| Unique labels (D21) | Within one category's full form (its inherited fields plus its own), no two visible fields share an Arabic label. A create, rename or category move (D7) is checked against the category's ancestors and its whole subtree. Labels are compared exactly after trimming, with no Arabic diacritic or letter-form normalisation. System Images fields are not compared (D23). Error 422 `catalog.label_taken`. | Otherwise one form can show two fields with the same name. | |
| Inheritance (D22) | A category's form is the fields of its ancestors, from the top of the tree down, then its own. Each group is sorted by `position`. A change to a parent field reaches every category below it at once, because the field is read from the parent, not copied. A subcategory cannot remove, hide or override an inherited field: those endpoints act on the field's own category only. | E2-05. | Copying fields into each child. |
| Automatic Images field (D23) | Every ad has its own image gallery (Epic 3), stored with the ad and not under any category field id (ADR 0011). The cover on ad cards is the first image of the gallery. The system Images field is configuration only: label, required flag, `max_files`, `max_size_mb`. Creating a main category creates its system Images field (`is_system = true`, label "الصور" / "Images", optional). It cannot be hidden (409 `catalog.system_field`) and its type cannot change. A category's effective gallery configuration is the system Images field of its main category in the current tree; every category under it shows it in the form. A system Images field on a category that is no longer a main category (after a move) is kept but ignored in the ad form. The Admin field list still shows it with `is_active: false`, and the same endpoints can edit it; edits take effect only if the category becomes a main category again. If that category becomes a main category again, its field is used again; a category that becomes a main category with none gets a new one with empty limits, so the settings apply. Because galleries do not depend on a field id, a move never removes, duplicates or loses ad images: the new configuration applies at once; ads with more or larger images than the new limits keep them and the owner must fix them at the next edit (D25). System Images fields are left out of the label check (D21, D7). Other `images` fields the Admin adds are ordinary fields. | E2-04 criterion 3. Optional because E7-06 tests "ads without an image". User answer 4. | A required image; photos keyed by a field id. |
| Media limits (D24) | `max_files` and `max_size_mb` empty means the setting is used: `default_max_images_per_ad` (10), `max_image_size_mb` (5), new `default_max_videos_per_ad` (1, range 1 to 10), `max_video_size_mb` (50). A settings change reaches every field that has no value of its own. Images: JPG, PNG, WebP. Uploaded video: MP4. Video links: YouTube only. A subcategory cannot override an inherited field's limits. The gallery limits come from the main category's system Images field (D23). | E2-04 criteria 1 and 2. | Copying the setting into each field. |
| Hooks for Epic 3 (D25) | `CategoryFormService::form(Category)` returns the merged visible fields with options, the gallery configuration and resolved limits; it serves hidden categories too (for editing existing ads) and says `can_hold_ads`. `CategoryFieldValidator::rules(Category)` returns Laravel rules for a values array keyed by field id. `CategoryFieldValidator::missingRequired(Category, array $values)` lists required visible fields with no value. `CategoryFieldValidator::galleryRules(Category)` returns the gallery limits, so the next edit refuses a gallery over the limits. Two posting checks (422 `catalog.category_not_postable`): `CategoryPostingRules::assertCanReceiveNewAd(Category)` for a new ad, an Admin moving an ad into the category (E3-07) and renewing or republishing an expired ad: the category must be a visible leaf subcategory. `CategoryPostingRules::assertCanKeepAd(Category)` for editing, pausing, resuming, resubmitting and approving an existing ad in its current category: the category must be a leaf subcategory; hidden is allowed. All tested with fake value arrays. | E2-06 and Epic 3 need them; ads do not exist yet. User answers 1, 2, 7 and 8. | One check for everything (it would block editing ads in hidden categories). |
| Value storage (D26) | Built in Epic 3: one row per value in `ad_field_values` with typed columns (text, number, boolean, date, option id), keyed by category field id, never by label. Renames keep values; hidden fields and fields no longer inherited after a move keep values. The image gallery is stored apart from field values, with the ad (D23). Recorded in ADR 0011. | E7-03 range and option filters need typed indexed columns. | One JSON column on ads. |
| Fixed ad attributes (D27) | Title, description and price are columns on the ad (Epic 3), not category fields. The image gallery also belongs to the ad (D23). | E7-05 sorts by price and E7-06 shows ads without a price. | Price as a dynamic field. |
| Main categories hold no ads (D31) | Restated from D4 (user point E): a main category cannot hold ads even with no children. The Admin creates a subcategory first. | User point E. | |
| Subtree moved event (D32) | `Modules\Catalog\Events\CategorySubtreeMoved` (moved category id, old parent id, new parent id, ids of every category in the subtree), dispatched after commit. Epic 7 listens and reindexes every ad of those categories in a queued job, because the search index stores each ad's ancestor ids (ADR 0010). Epic 2 dispatches it and tests that it is dispatched once. | User answer 6. | Reindexing inside the move request. |
| Cross-epic test cases (D33) | Behaviour that needs real ads, search or expiry is listed in the Epic 2 specs with `TC-E2-...` ids marked "Epic 3" or "Epic 7" and must be automated by those epics: ads under a hidden category stay live and editable and expire normally (searchable until Epic 7 D14; now hidden from visitors); pending ads are approved normally; renewal is refused; new required fields and gallery limits are asked at the next edit on real ads; reindexing after a move. Owning stories: E3-02, E3-03 (resubmitting an expired free ad is the renewal path), E3-04, E3-05, E3-06, E3-07, E4-08 (scheduled expiry), E7-02, E7-03, E7-04, E7-07. Table in `tasks.md`. | Faking ads, search and expiry in Epic 2 would test the fakes. | |

### Locations

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Location tree (D28) | Two fixed levels: governorate, then area. Table `locations`: `parent_id`, name (ar required, en optional), `position`, `hidden_at`. The Admin adds, edits, reorders, hides and removes. Removal only when nothing uses it: no children, no user with that area, no ad (`LocationUsage` interface, default "unused", Epic 3 binds the real one). Error 409 `locations.in_use`. Hidden locations are left out of the public tree; users and ads that point to them keep them. Since Epic 7 D14 (2026-12-20) an ad in a hidden area (or under a hidden governorate) is not shown to visitors. | E2-07 and the user's answer. | Any depth for locations. |
| Account and ad (D29) | `users.area_id` is nullable and must point to an area, not a governorate (422 `locations.must_be_area`). `PUT /api/v1/me/area` sets it; the account response shows it. The frontend uses it as the default in the ad form. The ad's location (Epic 3) must also be an area. Street, building and apartment are ordinary category fields. | E2-07 criteria 2 and 3. | Required area at registration. |
| Seed (D30) | A seeder adds the real 27 Egyptian governorates in Arabic and English and 3 to 6 well-known areas for each, marked as sample data. | No areas list exists; the Admin edits it. | |

### Storage, permissions, audit, cache

| Topic | Decision | Why | Rejected |
|---|---|---|---|
| Storage switch | New dependency `league/flysystem-aws-s3-v3` (approved 2026-12-06). `MEDIA_USE_R2` (true or false) in `config/filesystems.php` decides two disks: `media` (public files) is the R2 public bucket when true and the `public` disk when false; `private` is the R2 private bucket when true and the `local` disk when false. New env keys: `MEDIA_USE_R2`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`, `R2_BUCKET`, `R2_PRIVATE_BUCKET`, `R2_PUBLIC_URL`. The Epic 1 invoice signature moves to the `private` disk. Code only names `media` or `private`. Recorded in ADR 0012. | User decision; E11-03 wants R2 from the start. | Local only until E11-03. |
| Permissions | `categories.manage` (categories, fields, options) in `Catalog`, `locations.manage` in `Locations`. Arabic labels added. `permissions:sync` runs on deploy. | Same pattern as Epic 1. | One permission per action. |
| Audit | Every Admin write goes through `AuditLogger`: `category.created`, `category.updated`, `category.image_replaced`, `category.moved`, `category.reordered`, `category.hidden`, `category.shown`, `category.removed`, `category_field.created`, `category_field.updated`, `category_field.hidden`, `category_field.shown`, `category_field.reordered`, `category_field_option.created`, `.updated`, `.hidden`, `.shown`, `.reordered`, `location.created`, `.updated`, `.hidden`, `.shown`, `.removed`, `.reordered`. Arabic field names added to `lang/ar/audit.php`. | Epic 1 audit rule. | |
| Cache | The whole category tree (with fields and options) is cached in the failover cache under one key; the location tree under another. Every write clears its key after commit. Public endpoints and inheritance read from the cache. | The trees are small and read on every ad form. | Recursive SQL on every read. |
| Settings | New setting `default_max_videos_per_ad` (int, 1, range 1 to 10, public). | E2-04. | |

## Domain terms

See `GLOSSARY.md`: Category, Main category, Subcategory, Leaf category, Field type, Category field, Option, Inherited field, Hidden, Remove, Fixed ad attribute, Location, Governorate, Area.

## File architecture

```
modules/Catalog/
  CatalogServiceProvider.php  routes.php  config/catalog.php
  Contracts/CategoryUsage.php  Support/NoCategoryUsage.php  Events/CategorySubtreeMoved.php
  Enums/Permission.php
  FieldTypes/FieldType.php  FieldTypeRegistry.php  ShortText.php ... Video.php
  Models/Category.php  FieldType.php  CategoryField.php  CategoryFieldOption.php
  Repositories/(interfaces + Eloquent...)
  Services/CategoryService.php  CategoryTree.php  CategoryFieldService.php
           CategoryFormService.php  CategoryFieldValidator.php  CategoryPostingRules.php
  Http/ (controllers, Requests/, Resources/)
  Database/{Migrations,Factories,Seeders}/
  lang/{ar,en}/
modules/Locations/  (same shape: Location model, LocationUsage contract, LocationService, seeder)
modules/Identity/   users.area_id migration, PUT /me/area
modules/Settings/   default_max_videos_per_ad, invoice signature on the private disk
config/filesystems.php  media and private disks, R2 switch
```

## Build order

See `IMPLEMENTATION.md`: S0 confirm, S1 docs (done with this plan), S2 storage switch, S3 Catalog skeleton and field types, S4 category tree, S5 category fields and options, S6 inheritance and form schema, S7 media fields, S8 validators for Epic 3, S9 locations, S10 epic close.

## How we check it

- All 5 suites pass on MySQL, PHPStan reports 0 errors, Pint is clean.
- `php artisan route:list --path=api` shows the Catalog and Locations routes.
- The System test `AdminRoutesPermissionTest` passes for every new admin route.
- `/docs/api.json` lists every new endpoint.

## Accepted risk

A form read that starts just before a write can put a stale tree or field map back in the cache after the write cleared it; it lives at most the 600 second TTL, and the next write clears it again, so it is accepted.

## Open items

1. Done 2026-12-07: ClickUp E2-01 criterion 1 now says "any depth" (it said "two levels: main and sub")./
2. R2 account values (keys, buckets, public URL) are needed before `MEDIA_USE_R2=true`.
3. The final areas list; the seed is sample data.
