# Epic 8 (Placement and home CMS): Plan

Status: **confirmed 2026-12-20**. No code until the user says to start the build. GitHub: spec #109, tickets #110 to #118 (2026-12-20). ClickUp: descriptions, assignees and statuses updated 2026-12-20. Branch: `epic-8`, from `main` at `1d3998a` (Epic 7 merged to `dev` and `main`).

Story specs: `docs/epic-8/E8-NN-*.md`. Task list and links: `docs/epic-8/tasks.md`.

Source: [Epic 8: Placement and home CMS](https://app.clickup.com/t/123nktk1173) in ClickUp (8 stories, 28 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-8/` on 2026-12-20. Decisions D1 to D24 were settled with the user in a grilling session on 2026-12-20 (questions Q1 to Q24; decision Dn answers question Qn). Each story spec lists the ClickUp criteria word for word and the criteria as decided.

## Depends on earlier epics

- Epic 1: settings (`top_of_category_hours`, default 24, 1 to 720), Terms and Privacy with locked versions and acceptances, the audit log, roles and `permissions:sync`.
- Epic 2: the category tree, hidden categories.
- Epic 3: the ad, its states, the ad address `/ads/{id}-{slug}` (D35), uploads.
- Epic 4: package rights `home_page_slots`, `top_of_category`, `related_ads`, copied to each subscription; the owner switch `PUT /me/ads/{ad}/home-page` (`ads.show_on_home_page`, D21); move a free ad into a package (D24).
- Epic 7: the search index with `placement_rank`, `GET /api/v1/ads` with `sort=category`, the ad page with `related_ads` (D8, D12).

**Epic 2, 4 and 7 changes, approved by the user 2026-12-20, exactly these and nothing else:**

- GLOSSARY: "Category page" now says the queue order applies to leaf categories only; new terms Queue, Turn, Pin, Nomination, Home placement, Override placement, Home section, Related ads, Static page.
- Epic 7: PLAN D8 (Epic 8 sets the rank and adds `placement_order`, leaf pages only), D12 (`related_ads` filled), D13 (built in Epic 8); E7-04 criteria as decided item 1 (parent pages newest first); E7-07 (`related_ads`); IMPLEMENTATION known limits (the "rank 2 until Epic 8" line goes).
- Epic 4: D21 note (the switch becomes a nomination, turning it off ends the home placement, the owner ad response adds the nomination status); IMPLEMENTATION hand-off line.
- Epic 2: categories gain a slug address and `seo`; a hidden category's ads leave the queue.
- Epic 3: the ad response gains `seo`; the D35 slug is unchanged.
- Epic 1, 5 and 6: no change.

## What we build

- A top-of-category queue per leaf category with scheduled rotation (E8-01).
- Admin pins and reorder of the queue (E8-02).
- A home page built from Admin sections, served by one public endpoint (E8-03).
- Home placements of nominated paid ads in the home slider (E8-04) and Admin override placements (E8-05).
- Related ads on the ad page (E8-06).
- Static pages About, Contact and FAQ in Markdown (E8-07).
- Category slugs, `seo` data and a daily sitemap (E8-08).
- New permissions and the content manager grant (D20, D23, D24).

Not in this epic: server-side rendering and the page markup (frontend repo, ADR 0007); a per-category turn length (D4); Admin-created page keys (D12); version history for About, Contact and FAQ (D12); reviews (Epic 9).

## Decisions and why

| Decision | Choice | Why | Rejected |
|---|---|---|---|
| Queue membership (D1) | An ad is in its leaf category's queue only while it is live, visible (Epic 7 D14) and under an active subscription whose package allows top of category. Paused, suspended, hidden or stopped ads leave the queue. Only an ad's first entry ever takes first place; an ad that returns after a pause, hide or suspension re-enters at the end, so pausing and resuming cannot jump the queue. | ClickUp E8-01; user answer Q1. | Re-entering first after every return. |
| New ad position (D2) | On its first entry the ad takes first place at once and starts a full turn. The displaced ad becomes second, and its turn restarts when it reaches first place again. | ClickUp E8-01 criterion 3. | Making the new ad "next". |
| Rotation (D3) | A scheduled job runs every 5 minutes. When the first ad's turn has run its hours, it moves that ad to the end and reindexes that category's queue ads. The search document gains `placement_order` beside `placement_rank` (0 pinned, 1 queue, 2 free). Rotation accuracy is within 5 minutes. | ClickUp E8-01-TEST names the job run. | Computing the order from the clock at query time. |
| Turn length (D4) | One global setting, `top_of_category_hours` (exists). The queue screen shows it and links to it. A change applies from the next turn onward. | Already built; one value to explain. | Hours per category. |
| Pins (D5) | The Admin pins only ads that are in the queue. No limit on pins. Pinned ads stay first, in the Admin's order, and skip the rotation. A pin is removed when the ad leaves the queue. | User answer Q5. | Pinning any live ad, free ones included. |
| Reorder (D6) | The Admin reorders the pinned block and the rotating queue. Reordering the queue does not restart the current turn. | ClickUp E8-02 criterion 2. | |
| Where the order applies (D7) | The queue order applies only on a leaf category's own page (`sort=category` with a leaf `category`). A parent category page is newest first; keyword search is by relevance, as now. | One queue per leaf; no mixing of queues. | Mixing child queues on parent pages. |
| Nomination (D8) | The Epic 4 owner switch stays, as a nomination. In the slider screen the Admin sees only nominated, eligible ads (live paid ads whose package allows the home page) and places them with a start, an end and an order. The package's number caps the nominations, as now. The owner's ad response and the UI show the nomination status: `not_nominated`, `nominated` or `placed`. Turning the switch off ends an active home placement at once, with an audit entry. | Keeps Epic 4 D21 (the paying owner chooses) and ClickUp E8-04 (the Admin chooses). | Dropping the owner switch; showing nominated ads with no Admin step. |
| Home placements (D9) | One home slider placement list; the home page has at most one "paid ads slider" section. A placement shows only while its ad is live and visible; its time keeps running while the ad is paused. A paid placement ends when its subscription ends, even if its end time is later. An override placement ends only at its own end time. Start and end are to the hour, Cairo time. Default order newest first; the Admin reorders. | ClickUp E8-04, E8-05. | |
| Home sections (D10) | Four types. Banner: one image, an optional link, Arabic (required) and English alt text. Categories: main categories picked and ordered. Paid ads slider: a title only; its ads come from D9. Text block: Arabic (required) and English text. Each section has an optional start and end, to the hour, Cairo time, an order and a hidden flag. `GET /api/v1/home` (no login) returns the visible sections in order with their content, cached; the cache is cleared on every Admin change (D22). | ClickUp E8-03. | Free-form page builder. |
| Related ads (D11) | Same leaf category only, no fallback to the parent. Eligible: live, visible ads under an active subscription whose package has `related_ads`. Every 10 minutes the cache for each category picks 7 at random; the ad being viewed is dropped and the page shows up to 6, as ad cards. Free ads never fill the gap. | ClickUp E8-06. | A parent fallback; free filler ads. |
| Static pages (D12) | A fixed set: About, Contact and FAQ, seeded; no new keys. Each has one draft and one published copy, no history, Arabic required and English optional. Terms and Privacy stay in the existing versioned legal documents; the Admin page list shows all five. FAQ is one rich-text body. Public `GET /api/v1/pages/{key}` returns the published copy. | ClickUp E8-07; Epic 1 already versions Terms and Privacy. | Admin-created pages with their own slug. |
| Sitemap (D13) | A daily job builds `sitemap.xml` as a sitemap index, at most 50,000 URLs per file, stored on the public disk. It lists live, visible ads (the search index rule, Epic 7 D4) and visible categories. The frontend domain serves it. | ClickUp E8-08; API-only backend. | A live sitemap endpoint. |
| Slugs and SEO data (D14) | Categories get the address `/categories/{id}-{slug}`. A wrong or old slug still resolves by its id. Ad and category responses gain `seo {title, description}`, generated from the title or name, the location and the price. Server rendering stays in the frontend (ADR 0007). | ClickUp E8-08. | Stored slugs; SSR here. |
| Markdown (D15) | Static pages and text blocks are Markdown, rendered with `league/commonmark` (installed with Laravel) with `html_input: strip` and `allow_unsafe_links: false`. The API returns the Markdown and the safe HTML. A test proves scripts, raw HTML and `javascript:` links are removed. | No new package; safe by construction. | HTML cleaned by a new sanitizer package. |
| First entry (D16) | First place is given only on an ad's first entry ever into any queue. An ad the Admin moves to another leaf enters the new queue at the end. An ad that returns through a new subscription after being stopped enters at the end. A free ad moved into a package enters first (it is published now, Epic 4 D24); a moved paused ad gets that first entry when the owner resumes it. A replacement ad enters at the end. Stored on the ad as the time of its first queue entry. | It cannot be repeated: no move back from a package to free. | |
| One placement per ad (D17) | An ad has at most one active home placement at a time, paid or override. | Simple slider rules. | |
| Category slug language (D18) | The slug is made from the Arabic name with the ad slug rule (Arabic letters kept, at most 80 characters, cut on a word edge). | Arabic first. | English name. |
| Banner upload (D19) | The Admin uploads banner images through the existing upload flow, with a new upload kind `banner`, the same storage and the same 24-hour cleanup of unattached uploads. | Reuses the upload path. | A separate image endpoint. |
| Permissions (D20) | New: `placements.manage` (queue, pins, home placements, overrides), `home.edit` (sections), `pages.edit` and `pages.publish` (static pages, mirroring `legal.edit` and `legal.publish`). Super Admin holds all. The content manager role (`مدير محتوى`) gets `home.edit`, `pages.edit` and `pages.publish`. `placements.manage` stays with Super Admin only for now. | User answer Q20. | Giving placements to the content manager. |
| Sitemap URLs (D21) | Absolute URLs use `FRONTEND_URL`, moved into `config/app.php` as `frontend_url` (CORS keeps reading it). | One frontend address. | |
| Home cache (D22) | The `GET /api/v1/home` cache is cleared on every Admin change and also expires every 5 minutes, so a section or placement window opens and closes on time. | Windows are to the hour. | Clearing on change only. |
| Grant timing (D23) | `permissions:sync` gives `home.edit`, `pages.edit` and `pages.publish` to the content manager role only in the run that first creates those permissions. `AuthorizationSeeder` also gives the three, so fresh installs match. | An Admin who later removes one is not overruled on every deploy. | Granting on every run. |
| Missing role (D24) | If the content manager role is not found (renamed or deleted), `permissions:sync` skips the grant, prints a warning, writes it to the application log, and still succeeds. Tests cover both cases (role found, role missing). | A deploy never fails on this. | Failing the command. |

## Audit

Every pin, unpin, reorder, home placement create, change and end (Admin or owner un-nomination), override, section change and page publish writes an audit entry with old and new values.

## Known limits (accepted)

- Rotation is accurate to within 5 minutes (D3).
- Related ads are the same for every ad in a category for 10 minutes, apart from dropping the viewed ad (D11).
