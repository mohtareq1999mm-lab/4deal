# Epic 8 implementation record

What was built, where, and what is still open. The decisions are in [PLAN.md](PLAN.md); this file records the code. Finished at the epic close (#118).

Integration branch: `epic-8` (from `main` at `1d3998a`). Spec #109.

## Built

| Ticket | Result | Code | Tests |
|---|---|---|---|
| #110 | New permissions `placements.manage`, `home.edit`, `pages.edit`, `pages.publish`. `permissions:sync` gives the content manager role the last three only in the run that first creates them; a missing role is skipped with a warning on screen and in the log, and the command still succeeds. `AuthorizationSeeder` gives the same three. | `modules/Authorization` (PermissionService, SyncPermissionsCommand, seeder), `modules/Ads` and `modules/Settings` permission enums | TC-E8-07-08, -09 |
| #111 | Category-top queue per leaf category: live, visible ads under a running subscription whose package allows top of category. First entry ever takes first place; every other entry goes to the end. `ads:rotate-queues` every 5 minutes. Index fields `placement_rank` (0 pinned, 1 queue, 2 free) and `placement_order`; the `category` sort uses them only for a leaf category. | `modules/Ads` (AdQueueService, AdQueueRepository, RotateCategoryQueuesCommand, AdSearchDocument, PublicAdSearchService), `routes/console.php`, `config/scout.php` | TC-E8-01-01 to -16 |
| #112 | Admin queue view, pin, unpin and reorder under `admin/placements/categories/{category}/queue` (`placements.manage`); pinned ads rank 0 and skip rotation; reorder keeps the running turn; audited. | `modules/Ads` (AdQueueControlService, AdminQueueController) | TC-E8-02-01 to -07 |
| #113 | Home sections (banner, categories, paid ads slider at most one, text block) with order, hide and optional start and end to the hour in Cairo time; `admin/home/sections` (`home.edit`); public `GET /api/v1/home`, cached 5 minutes and cleared on every change; banner upload kind; shared `App\Support\Markdown\SafeMarkdown`. | `modules/Settings` (HomeSectionService, HomePageService), `modules/Ads/Services/MediaUploadService`, `app/Support/Markdown` | TC-E8-03-01 to -10 |
| #114 | Home placements: Admin eligible list, place, change, end and reorder under `admin/placements/home` (`placements.manage`); one current placement per ad; paid placements need a nominated, live, visible ad with a running subscription and end with it; overrides take any live visible ad and ignore subscription end and the package number; owner ad response `home_page_status`; turning the Epic 4 switch off ends the placement; the home slider lists current placements as ad cards. | `modules/Ads` (HomePlacementService, AdminHomePlacementController, OwnerAdResource, AdLifecycleService) | TC-E8-04-01 to -10, TC-E8-05-01 to -05 |
| #115 | `related_ads` on the ad page: up to 6 ad cards from the same leaf, paid ads whose package allows related ads and whose subscription runs; 7 random ids cached per category for 10 minutes. | `modules/Ads/Services/PublicAdService` | TC-E8-06-01 to -06 |
| #116 | Static pages about, contact, faq (seeded, no new keys): draft with `pages.edit`, publish with `pages.publish`, Markdown through `SafeMarkdown`; public `GET /api/v1/pages/{key}`; Admin list also shows Terms and Privacy. | `modules/Settings` (StaticPageService, StaticPageController) | TC-E8-07-01 to -07, -10 |
| #117 | Category address `/categories/{id}-{slug}` and `GET /api/v1/categories/{id-slug}`; `seo {title, description}` on public ads and categories; `FRONTEND_URL` as `config('app.frontend_url')`; `sitemap:build` daily at 01:00 Cairo. | `modules/Catalog`, `modules/Ads` (AdSeo, SitemapService, BuildSitemapCommand) | TC-E8-08-01 to -06 |
| #118 | Epic close: code review and fixes (below), this file, `commendfile.md` section 8. | | TC-E8-01-12 to -16, TC-E8-03-10 |

## Runbook

- Rotation and sitemap are scheduled jobs; both need the scheduler cron. See `commendfile.md` section 8.
- After deploy: `php artisan migrate`, `php artisan permissions:sync`, `php artisan scout:sync-index-settings` (the index gains the sortable `placement_order`).
- A stuck queue: `php artisan ads:rotate-queues` runs one rotation by hand; reindex with `php artisan ads:reindex`.
- `FRONTEND_URL` must hold the public frontend address (sitemap URLs and CORS).

## Earlier epics changed (approved 2026-12-20)

- GLOSSARY: "Category page" now says the queue order applies to leaf categories only; new terms Queue, Turn, Pin, Nomination, Home placement, Override placement, Home section, Related ads, Static page.
- Epic 7: PLAN D8, D12, D13, E7-04, E7-07 and IMPLEMENTATION known limits updated (`placement_rank` is now set, `related_ads` is filled).
- Epic 4: D21 note (the switch is a nomination) and the IMPLEMENTATION hand-off line.
- Epic 2 E2-01 and Epic 3 E3-10: notes for category slugs, `seo` and the queue.

## Code review (2026-12-20)

Two parallel reviews of `1d3998a...17244cb`, standards and spec, shown apart. Fixed at the close (`c71e4c7`): the queue now uses the same "running subscription" rule as home placements, so an ad leaves the queue at its subscription end and the rotation job drops ended ads; every category write also clears the home cache (D22); page draft and publish audit the old and new content; tests for return after suspension, after a hidden category, after a new subscription, a moved paused ad on resume and an ended subscription; `@errors` 422 on the section reorder; the two delete routes answer 200 with a message like the rest of the repo (was 204 and an empty 200); CORS reads `env('FRONTEND_URL')` again; inline comments in new migrations became PHPDoc.

Accepted and left (judgement calls): the "same ids" list check is written in a few services; the placement window travels as two strings; audit action names are string literals; `PermissionService` keeps the skipped roles as state and the warning is logged and printed; the public `GET /home` sits in the Admin sections controller; `AdQueueService` and `AdQueueControlService` are close in name; `AdQueueControlService::view` takes a lock to read. Pre-existing from Epic 4 #68: the corrupted docblock at `AdEditService` line 27.

## Known limits

- `ads:reindex` does not sync the queue; it reads the stored queue columns only.
- A subscription end is not audited as a placement end; the placement just stops being current.
- An owner pause can leave a paused ad in the slider for up to 5 minutes (the home cache); a pause clears the nomination, so after a resume the ad reads as `placed`.
- Placement errors reuse `ads.invalid_state` (409).
- Two simultaneous creates of the slider section hit the unique index and give 500 instead of 422.
- Rotation is accurate to within 5 minutes; related ads are one pick per category for 10 minutes; the TTL tests assert the constants, not elapsed time.
- Related candidate ids are loaded without a limit before 7 are picked; the public static page is not cached; categories are in one sitemap file; Catalog imports `Ads\Support\AdSlug`.
- A free ad moved into a package takes first place once (D16): it can pass older paid ads by paying.

## Open

- Merge `epic-8` into `dev`, then `dev` into `main` (needs the user's go-ahead).
- The 43 `.junie/` files that commit `484d050` deleted (user to decide whether to restore them).
- Epic 7 review findings (user to decide).
- Epic 8 FE and UI sub-tasks stay with the frontend team.
- Restore the PHP 8.4 install; delete the empty folder `C:\Users\mohta\Desktop\4deal\backend\4deal-epic-6` by hand.
