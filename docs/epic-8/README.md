# Epic 8: Placement and home CMS

ClickUp: [Epic 8: Placement and home CMS](https://app.clickup.com/t/123nktk1173) (pulled 2026-12-20). Wave 5, priority P1, teams BE, FE, UI.

Paid ads get extra exposure at the top of their category, on the home page and in related ads, and the Admin controls the home page from a CMS.

Status: pulled from ClickUp and grilled 2026-12-20, decisions D1 to D24 in [PLAN.md](PLAN.md); GitHub spec and tickets created and ClickUp updated 2026-12-20; built and reviewed 2026-12-20 on `epic-8` (not merged). The build record is in [IMPLEMENTATION.md](IMPLEMENTATION.md). Changes to Epic 2, 3, 4 and 7 docs are listed in PLAN.md. Each story file lists the ClickUp criteria word for word, the criteria as decided and the test cases.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E8-01 | Category-top queue | P1 | sprint-8 | [E8-01-category-top-queue.md](E8-01-category-top-queue.md) |
| E8-02 | Admin control of the queue | P1 | sprint-8 | [E8-02-admin-queue-control.md](E8-02-admin-queue-control.md) |
| E8-03 | Home page sections | P1 | sprint-9 | [E8-03-home-page-sections.md](E8-03-home-page-sections.md) |
| E8-04 | Home slider ads | P1 | sprint-9 | [E8-04-home-slider-ads.md](E8-04-home-slider-ads.md) |
| E8-05 | Admin override | P1 | sprint-9 | [E8-05-admin-override.md](E8-05-admin-override.md) |
| E8-06 | Related ads | P1 | sprint-9 | [E8-06-related-ads.md](E8-06-related-ads.md) |
| E8-07 | Static pages | P1 | sprint-9 | [E8-07-static-pages.md](E8-07-static-pages.md) |
| E8-08 | SEO basics | P1 | sprint-9 | [E8-08-seo-basics.md](E8-08-seo-basics.md) |

All stories: decision status Confirmed. 8 stories, 28 sub-tasks. ClickUp links are in [tasks.md](tasks.md).

## GitHub

Spec #109. Tickets, all `ready-for-agent`, sub-issues of #109:

| Ticket | Work | Stories | Blocked by |
|---|---|---|---|
| #110 | Permissions and the content manager grant | E8-07 | |
| #111 | Category-top queue, first entry and rotation | E8-01 | |
| #112 | Admin pins and reorder of the queue | E8-02 | #110, #111 |
| #113 | Home sections, GET /home and safe Markdown | E8-03 | #110 |
| #114 | Home placements, nomination status and Admin override | E8-04, E8-05 | #113 |
| #115 | Related ads on the ad page | E8-06 | |
| #116 | Static pages About, Contact and FAQ | E8-07 | #110, #113 |
| #117 | Category slugs, SEO data and daily sitemap | E8-08 | |
| #118 | Epic close | all | #110 to #117 |

## What earlier epics already built

- Package rights (Epic 4): `home_page_slots`, `top_of_category`, `related_ads` on the package and the subscription. The owner switch `PUT /me/ads/{ad}/home-page` sets `ads.show_on_home_page` up to the package's number (Epic 4 D21).
- Setting `top_of_category_hours`, default 24, range 1 to 720 (Epic 1).
- Terms and Privacy with draft, publish, locked versions and acceptance records (Epic 1, `legal-documents/{type}`).
- Ad address `/ads/{id}-{slug}` (Epic 3 D35). Categories have no slug.
- Search document field `placement_rank` (0 pinned, 1 paid queue, 2 free), 2 for every ad until this epic; `related_ads` on the ad page, empty until this epic (Epic 7 D8, D12).
