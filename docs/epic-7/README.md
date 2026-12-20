# Epic 7: Search and discovery

ClickUp: [Epic 7: Search and discovery](https://app.clickup.com/t/123nktk1172) (pulled 2026-12-20). Wave 4, priority P0, teams BE, FE, UI.

Visitors find ads by word, category, location and fields, and see them in a clear order. A separate search engine, run in Docker, holds a copy of the live ads.

Status: pulled from ClickUp and grilled 2026-12-20, decisions D1 to D22 in [PLAN.md](PLAN.md); GitHub spec and tickets created and ClickUp updated 2026-12-20; not built yet. Changes to Epic 2 and Epic 3 (hidden category or area, D14, D18) are listed in PLAN.md. Each story file lists the ClickUp criteria word for word, the criteria as decided and the test cases.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E7-01 | Search index | P0 | sprint-7 | [E7-01-search-index.md](E7-01-search-index.md) |
| E7-02 | Keyword search | P0 | sprint-7 | [E7-02-keyword-search.md](E7-02-keyword-search.md) |
| E7-03 | Filters | P0 | sprint-8 | [E7-03-filters.md](E7-03-filters.md) |
| E7-04 | Category page order | P0 | sprint-8 | [E7-04-category-page-order.md](E7-04-category-page-order.md) |
| E7-05 | Sorting | P0 | sprint-8 | [E7-05-sorting.md](E7-05-sorting.md) |
| E7-06 | Ad card | P0 | sprint-8 | [E7-06-ad-card.md](E7-06-ad-card.md) |
| E7-07 | Ad page | P0 | sprint-8 | [E7-07-ad-page.md](E7-07-ad-page.md) |

All stories: decision status Confirmed. 7 stories, 23 sub-tasks. Assignees and ClickUp links are in [tasks.md](tasks.md).

## GitHub

Spec #99. Tickets, all `ready-for-agent`, sub-issues of #99:

| Ticket | Work | Stories | Blocked by |
|---|---|---|---|
| #100 | Search engine and index (Docker, CI, normalizer, reindex) | E7-01, E7-02, E7-05 | |
| #101 | Hidden category or area hides its ads from visitors | E7-01, E7-07 | #100 |
| #102 | Keyword search endpoint, card data, 503 and search alerts | E7-02, E7-06 | #100 |
| #103 | Filters | E7-03 | #102 |
| #104 | Category page order and sorting | E7-04, E7-05 | #102 |
| #105 | Ad page additions | E7-07 | #100 |
| #106 | Epic close | all | #100 to #105 |
