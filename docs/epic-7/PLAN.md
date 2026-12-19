# Epic 7 (Search and discovery): Plan

Status: **confirmed 2026-12-20**. No code until the user says to start the build. GitHub: spec #99, tickets #100 to #106 (2026-12-20). ClickUp: descriptions, assignees and statuses updated 2026-12-20. Branch: `epic-7`, from `main` at `fc43301` (Epic 6 merged to `dev` and `main`).

Story specs: `docs/epic-7/E7-NN-*.md`. Task list and links: `docs/epic-7/tasks.md`.

Source: [Epic 7: Search and discovery](https://app.clickup.com/t/123nktk1172) in ClickUp (7 stories, 23 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-7/` on 2026-12-20. Decisions D1 to D22 were settled with the user in a grilling session on 2026-12-20 (questions Q1 to Q22; decision Dn answers question Qn). Each story spec lists the ClickUp criteria word for word and the criteria as decided.

## Depends on earlier epics

- Epic 2 and Epic 3: the category tree, category fields (`is_filterable`), options, locations, the ad and its typed field values (ADR 0011), the public ad page (`GET /api/v1/ads/{ad}`).
- Epic 4: paid ads (`source = subscription`, `subscription_id`), renew and move into a package.
- Epic 3 hand-over (`docs/epic-3/IMPLEMENTATION.md`): every query filters `expires_at > now()`; search reads the ad row, never the open revision; reindex on `AdMoved`, `AdExpired`, `AdPurged`, status changes and `CategorySubtreeMoved`.

**Epic 2 and Epic 3 changes (D14, D18), approved by the user 2026-12-20, exactly these and nothing else:**

- The public ad lookup (ad page and contact reveal) also needs a visible category (with all its ancestors) and a visible area and governorate.
- Category and location hide: a warning with the number of affected live ads (D17); hide and unhide reindex the affected ads (D5).
- Docs: the "Hidden" glossary entry, ADR 0010 (one status line, D16), `docs/epic-2/E2-01-manage-categories.md`, `docs/epic-2/IMPLEMENTATION.md`, `docs/epic-2/api/locations.md`, `docs/epic-3/PLAN.md` D36.
- Tests: TC-E2-01-27, TC-E2-01-32 and every public-ad or contact test on a hidden category or area are rewritten to the new rule, not deleted.

## What we build

- A Meilisearch search index that mirrors the live ads, kept in step on every change, rebuildable without downtime (E7-01).
- One public endpoint for keyword search and the category page, with Arabic spelling and digit normalization (E7-02).
- Filters by category, location and filterable fields (E7-03).
- The category page order, ready for Epic 8 pinning and the paid queue (E7-04).
- Sorting, including most good reviews with stored review counts (E7-05).
- The data for the fixed ad card (E7-06).
- Additions to the public ad page (E7-07).
- Search health check, alert and a clear 503 when the engine is down.

Not in this epic: home page slots, top of category, related-ads selection, Admin pinning, the paid queue and the sitemap (Epic 8, D13); reviews themselves (Epic 9); server-side rendering (frontend repo); a MySQL fallback for search (D21); an autoheal container (D22).

## Decisions and why

| Decision | Choice | Why | Rejected |
|---|---|---|---|
| Engine (D1) | Meilisearch through Laravel Scout, both already installed. The ClickUp "test the candidates on real Arabic ads" is met by an automated test set of real Arabic ad samples covering every spelling case of E7-02-TEST. Another engine is looked at only if Meilisearch fails that set. | Installed packages first; no new dependency. | Installing Typesense or Elasticsearch to compare. |
| Arabic normalization (D2) | One shared normalizer, used for the indexed text and for the query: alef forms أ إ آ to ا, ة to ه, ى to ي, diacritics and tatweel removed, Arabic-Indic and Eastern Arabic digits to 0 to 9 (D20). | Same result on any engine; testable on its own. | Trusting the engine's own folding. |
| Docker and CI (D3) | `docker-compose.yml` with only Meilisearch: the official image at a pinned version (checked against the release page at build time), master key from `.env`, a data volume, a healthcheck, port bound to 127.0.0.1, `restart: unless-stopped`. `.env.example` gets `SCOUT_DRIVER`, `SCOUT_QUEUE`, `MEILISEARCH_HOST`, `MEILISEARCH_KEY`, `MEILI_ENV`. GitHub CI runs a Meilisearch service; search tests run against the real engine, none skipped. | Same engine locally, in CI and in production. | Scout's collection driver in tests. |
| Index content (D4) | One `ads` index with only live ads whose `expires_at` is in the future. Each document: title, description and field values (normalized text, option names in Arabic and English); the leaf category and all its ancestors; the area and its governorate; typed values of filterable fields; price, `published_at`, `expires_at`, featured, `placement_rank`, `good_review_count`, `rating_average`. Every query also filters `expires_at > now`, because the expire job runs only daily at 00:05. | One source for search, filters, order and the card. | One index per category. |
| Keeping in step (D5) | The ad is Searchable; "searchable" means live, not expired, and visible (D14). Every save of the ad row reindexes it on the queue, so pause, resume, stop, renew, move into a package and reject need no new events. A queued job also reindexes the affected ads after an edit is approved, an Admin moves an ad, a category subtree moves, and a category, area or option is renamed, hidden or shown. Index jobs run on the failover queue with 5 tries and a growing backoff; a final failure goes to `failed_jobs` and the failed-job alert. `ads:reindex` builds a fresh index and swaps it in, so search is never empty during a rebuild. | Every write already goes through the ad model; a swap keeps search up. | Flush then import (search empty meanwhile). |
| Endpoint (D6) | `GET /api/v1/ads` serves keyword search and the category page: `q`, `category`, `area`, `filters[...]`, `sort`, `page`, `per_page` (max 100). No login. The existing `api` limit (240 a minute per IP). Standard envelope and paginated `meta`. | One contract for the frontend. | Separate search and category endpoints. |
| Filters (D7) | A category includes every leaf under it; a governorate includes its areas. Field filters need `category` and count only fields marked filterable for it. Number and date: `min` and `max`. Single choice: one or more options. Multi choice: any of the chosen options. Yes or no: the value. An ad with no value for a filtered field does not match. A hidden field or option, or a field that is not filterable: 422. | ClickUp E7-03; ADR 0011 typed values. | Free-text filters on text fields. |
| Category order (D8) | Each document carries `placement_rank`: 0 pinned by an Admin, 1 paid queue, 2 free. Until Epic 8 every ad is 2, so the category page is newest first. Keyword search orders by relevance and ignores the rank. | Epic 8 only sets the rank; nothing else changes. | Waiting for Epic 8. |
| Sorting (D9) | `relevance` (default with a word), `category` (default without a word), `newest`, `price_asc`, `price_desc`, `featured`, `good_reviews`. Ads without a price come last in both price sorts. `good_reviews`: count of 4 and 5 star reviews, then higher average, then newest. New columns `ads.good_review_count` and `ads.rating_average`, 0 now; Epic 9 fills them. | ClickUp E7-05. | Computing review counts at query time. |
| Featured and New (D10) | Featured: the ad is published under a subscription. New: `published_at` less than 24 hours ago. | No new flag to keep in step. | A stored featured flag. |
| Card data (D11) | Each result: `id`, `path`, `title`, `price` (null when none), first image URL, area and governorate names in the reader's language, `published_at`, `is_featured`, `is_new`. Never contact details. | ClickUp E7-06, card is fixed. | Configurable card fields. |
| Ad page (D12) | `GET /api/v1/ads/{ad}` adds `is_featured`, a rating box (ad stars and advertiser stars, null until Epic 9) and `related_ads` (empty until Epic 8). Server-side rendering is done by the frontend repo; the backend keeps the page public and free of contact details. | API-only backend (ADR 0007). | SSR in this repo. |
| Out of scope (D13) | Home page slots, top of category, related-ads selection, pinning, the paid queue and the sitemap are Epic 8. Epic 7 leaves only the `placement_rank` and `related_ads` hooks. | Keeps the epic to discovery. | |
| Hidden category or area (D14) | An ad whose category (or any ancestor) or area (or its governorate) is hidden is not shown to visitors at all: not in search, not on the ad page (404), not in contact reveal. The owner still sees it in their own list, and its time keeps running. Filtering by a hidden category or area: 422 on `category` or `area`. Replaces the Epic 2 rule (ADR 0010, Epic 2 D8, Epic 3 D36) that such ads stay live and searchable. | User decision 2026-12-20. | Keeping hidden-category ads visible. |
| Production (D15) | Self-hosted in Docker on the backend server, next to the app and the database. No backup; `ads:reindex` rebuilds the index. `MEILI_ENV=production` (master key of at least 16 bytes, no dashboard), port on the private network only, master key in the server's secrets, the app uses the default admin API key. Container `mem_limit: 1g`, `MEILI_MAX_INDEXING_MEMORY=512Mb`, `MEILI_MAX_INDEXING_THREADS=2`; raise to 2 GB at about 50,000 to 100,000 live ads. Estimates (measured in the build with 10,000 and 100,000 seeded ads): 10,000 ads about 200 to 300 MB in use, 150 to 300 MB on disk; 100,000 ads about 0.5 to 1 GB in use, 1.5 to 3 GB on disk. | No monthly bill; data stays on our servers; fits whatever server E11-02 chooses. | Meilisearch Cloud (from $20 a month on its official page). |
| ADR 0010 (D16) | One status line added: superseded in part by Epic 7 D14. The body stays. | ADRs 0001 to 0012 stay; decisions live in PLAN.md. | A new ADR. |
| Hide warning (D17) | Admin hide of a category or location with live, unexpired ads under it answers 409 `catalog.hide_has_live_ads` or `locations.hide_has_live_ads` with `meta.live_ads_count`. The Admin UI shows the count in a clear confirmation, then repeats the call with `confirm: true`. With no affected ads, hiding works at once. Unhide needs no warning. Admin endpoints only. | The Admin sees the cost before ads disappear. | A separate preview endpoint. |
| Epic 2 and 3 changes (D18) | Exactly the list under "Depends on earlier epics". Tests are rewritten to the new rule, never deleted. | User approval 2026-12-20. | |
| New after renew (D19) | Kept as built: renew and a move into a package reset `published_at`, so the ad is New again and rises in "newest". | A free renewal is limited by the allowance; a move into a package is paid. Both are a real new publication. | A `first_published_at` column. |
| Digits (D20) | The normalizer also maps ٠ to ٩ (U+0660 to U+0669) and ۰ to ۹ (U+06F0 to U+06F9) to 0 to 9, in the index, in the query, and on price and number-filter inputs. | Users type either digit set. | |
| Search down (D21) | Keyword search and the category page answer 503 `search.unavailable` with a message in the reader's language ("Search is unavailable right now. Please try again shortly.") and `Retry-After: 30`; the client gives up after about 2 seconds. No MySQL fallback. Everything else reads MySQL and keeps working: ad page, posting, accounts, payments, coupons. Index updates are queued, so a save never fails because search is down. `search:check` runs every minute from the scheduler and alerts by email when search goes down, every 30 minutes while it stays down, and once when it is back. `/up` stays app-only. | The category page is the most important page; the failure must be fast, clear and alerted. | A fallback (two copies of filters and order). |
| Hung engine and alert check (D22) | Crashes and reboots restart automatically (`restart: unless-stopped`). A running but hung engine: the down alert, then a person runs `docker compose restart meilisearch` and `php artisan search:check` (runbook in IMPLEMENTATION.md). The alert channel is email only, to `ALERT_EMAIL`, sent at once (not queued), through the same path as the failed-job alert. `php artisan search:check --test-alert` sends a test alert and prints the recipient; with `ALERT_EMAIL` empty it fails with exit code 1. Run it after every deploy. | No root-level Docker socket access for an autoheal container. | An autoheal container. |

## Known limits (accepted)

- If the whole server is down, the scheduler is down too and no alert is sent; only an outside uptime monitor catches that (Epic 11, E11-05).
- Memory numbers are estimates until measured in the build.
