# Epic 7 implementation record

What was built, where, and what is still open. The decisions are in [PLAN.md](PLAN.md); this file records the code. Finished at the epic close (#106).

Integration branch: `epic-7` (from `main` at `fc43301`). Spec #99.

## Built

| Ticket | Result | Code | Tests |
|---|---|---|---|
| #100 | Meilisearch through Scout. `docker-compose.yml` (only Meilisearch, pinned `v1.60.2`), `.env.example` keys, a Meilisearch service in CI. `SearchTextNormalizer` (alef forms, taa marbuta, alef maqsura, diacritics, tatweel, both Arabic digit sets). The ad is Searchable through `AdSearchDocument` (live, unexpired, visible category chain and area). New columns `ads.good_review_count` and `ads.rating_average` (0). Queued index sync (5 tries, backoff 10, 30, 120, 600 s; final failure reaches the failed-job alert). `ReindexAds` job after Admin move, category subtree move, edit approval, and rename or hide of a category, area or option. `ads:reindex` builds `ads_rebuild`, swaps, deletes the old index. | `app/Support/Search`, `config/scout.php`, `modules/Ads` (Models/Ad, Support/AdSearchDocument, Services/AdSearchIndexService, Jobs/ReindexAds, Console/ReindexAdsCommand, Repositories/*AdSearchRepository) | TC-E7-01-01, -02, -03, -06, -07, -10, TC-E7-02-02, -03, TC-E7-05-06 |
| #101 | An ad in a hidden category (or any ancestor) or a hidden area (or governorate) is hidden from visitors: the public ad page, contact reveal and contact events answer 404. Admin hide of a category or location with live ads answers 409 `catalog.hide_has_live_ads` or `locations.hide_has_live_ads` with `meta.live_ads_count` until `confirm: true`. | `modules/Ads` (EloquentPublicAdRepository, AdLiveCount), `modules/Catalog`, `modules/Locations` (contracts `CategoryLiveAds`, `LocationLiveAds`, Hide*Request) | TC-E7-01-04, -05, TC-E7-07-04, -05; TC-E2-01-32 rewritten |
| #102 | `GET /api/v1/ads` with `q`, `page`, `per_page`; the ad card; 503 `search.unavailable` with `Retry-After: 30` and a 2 s timeout; `search:check` (scheduler every minute) with down, 30-minute reminder and back mails; `search:check --test-alert`. | `modules/Ads` (PublicAdSearchController, PublicAdSearchService, MeilisearchPublicAdSearchRepository, SearchHealth, SearchCheckCommand), `app/Support/Mail/SearchAlertMail` | TC-E7-02-01, -04 to -08, TC-E7-06-01 to -03, TC-E7-01-08, -09 |
| #103 | Filters `category`, `area`, `filters[field id]` (number and date min/max, single choice, multi choice, yes or no). Unknown or hidden category, area, field or option answers 422. | `modules/Ads/Services/PublicAdFilters` | TC-E7-03-01 to -08 |
| #104 | `sort`: relevance, category, newest, price_asc, price_desc, featured, good_reviews. Category order is `placement_rank` then newest (rank is 2 for every ad until Epic 8). | `modules/Ads` (SearchAdsRequest, repository sort rules), `config/scout.php` | TC-E7-04-01 to -04, TC-E7-05-01 to -05 |
| #105 | Ad page adds `is_featured`, `rating` (nulls until Epic 9; Epic 9 D12) and `related_ads` (empty until Epic 8). | `modules/Ads/Http/Resources/PublicAdResource` | TC-E7-07-01 to -03 |
| #106 | Epic close: code review and fixes (below), the ad price accepts Arabic digits (D20), this file. | `modules/Ads/Services/AdInput`, `CreateAdRequest` | TC-E7-02-09 |

## Runbook (search down)

1. The alert email arrives at `ALERT_EMAIL`.
2. `docker compose restart meilisearch`
3. `php artisan search:check` (it asks the engine for health and runs one real search on the `ads` index, so it also fails for a lost index or a missing sortable attribute; then run `php artisan scout:sync-index-settings` and, if the index was lost, `php artisan ads:reindex`)

After every deploy: `php artisan scout:sync-index-settings` or `php artisan ads:reindex` (a missing index is created without its settings, and `sort=featured` fails without `is_featured` as sortable), then `php artisan search:check --test-alert` (exits 1 when `ALERT_EMAIL` is empty). More commands: `commendfile.md` section 7.

## Earlier epics changed (approved 2026-12-20, D14, D18)

- Epic 2 and 3: the public ad lookup needs a visible category chain and area (#101); category and location hide warn with the live ad count; hide and unhide reindex. Tests rewritten to the new rule, none deleted. Docs: glossary "Hidden", ADR 0010 status line, Epic 2 and Epic 3 plans.

## Code review (2026-12-20)

Two parallel reviews of `fc43301...948efdd`, standards and spec, shown apart. Fixed at the close: two Scramble docblocks that PowerShell had corrupted (`SearchAdsRequest` sort text, `PublicAdResource` class text), the `ads:reindex` spelling in PLAN D15, 422 and 404 in `@errors` of both hide routes, and the Arabic-digit price on create (D20, TC-E7-02-09). Accepted and left (judgement calls): the search services name the Meilisearch client and `Ad` model directly instead of hiding all engine calls behind a repository; the alert mail text is English only, like the failed-job alert; `SearchHealth` repeats the recipient lookup of `FailedJobAlerter`; test names use the repo style `test_t_c_e7_..`.

## Review fixes 2026-12-20, second round

`search:check` now also runs one probe search on the `ads` index (limit 1, sort `is_featured` and `placement_order`) and treats any engine error, 4xx or missing index as down (D22). A lost index (`index_not_found`) now answers 503 `search.unavailable` like any engine failure (D21); an existing index with no documents still answers an empty page. `SearchHealth` records the down state only after the down mail was sent, so a failed send is retried and no recovery mail follows it. Tests: TC-E7-01-11 to -13 and TC-E7-02-10 new; TC-E7-01-02 covers stop, renew, move into a package, reject, delete and purge; TC-E7-01-07 asserts the 10, 30, 120 and 600 second backoff; TC-E7-01-10 runs on the `failover` queue; TC-E7-05-04 renews through the owner path.

## Known limits

- Meilisearch counts at most 1000 hits: pages past 1000 are empty and `meta.total` stops at 1000 (`shortcut:` comment in `MeilisearchPublicAdSearchRepository`).
- An ad saved while `ads:reindex` runs can be missing from the new index until its next save (`shortcut:` comment in `AdSearchIndexService::rebuild`).
- Date filters work, but an Admin cannot mark a date field filterable (Epic 2 rule TC-E2-03-03). Decision for the user.
- No price min/max filter (not in the story). The Arabic decimal separator is not mapped.
- The ad page `values` hold raw ids and values by field id, with no per-field label texts. Follow-up if the frontend needs them.
- If the whole server is down, no alert goes out (Epic 11, E11-05).
- Review columns are 0 until Epic 9. (Epic 9: docs/epic-9/PLAN.md D9.)
- `CategoryTree` and `LocationTree` are cached 10 minutes; a category or area created outside the services can look unknown to the filter for a short time.

## Open

- Decide whether date fields may be marked filterable.
- Merge `epic-7` into `dev`, then `dev` into `main` (needs the user's go-ahead).
- Restore the PHP 8.4 install (it lost `php.exe`, `php.ini`, `extras\`); runs used PHP 8.5.
- Delete the empty folder `C:\Users\mohta\Desktop\4deal\backend\4deal-epic-6` by hand.
