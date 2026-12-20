# E7-04 Category page order

ClickUp: [E7-04 Category page order](https://app.clickup.com/t/123nktk118q) (pulled 2026-12-20). Priority: P0. Teams: BE, FE. Sprint: sprint-8. Decision status: Confirmed.

GitHub: #104. Spec #99.

User story: As an advertiser with a package, I want my ad shown first in its category, so that more buyers see it.

## Acceptance criteria (word for word)

1. The order is: Admin-pinned ads, then the paid queue (Epic 8), then free ads, newest first.
2. Keyword search results do not use this order.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-04-BE | [123nktk11ey](https://app.clickup.com/t/123nktk11ey) | Ordering for category pages |
| E7-04-FE | [123nktk11ez](https://app.clickup.com/t/123nktk11ez) | Category page |
| E7-04-TEST | [123nktk11f0](https://app.clickup.com/t/123nktk11f0) | Pinned, queue and free ads appear in the right order; search ignores the queue |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-04-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D6, D8, D13, D14 in [PLAN.md](PLAN.md).

1. The category page is `GET /api/v1/ads?category=...` without `q`; its default sort is `category`: `placement_rank` (0 pinned, 1 paid queue, 2 free), then newest. Until Epic 8 every ad has rank 2, so the page is newest first. Changed by Epic 8 (D7): the rank order applies only on a leaf category's own page; a parent category page is newest first.
2. With `q` the default is relevance and the rank is ignored.
3. A hidden category's page: 422 on `category` (D14).
4. Pinning and the paid queue are built in Epic 8; Epic 7 only stores the rank.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-04-01 | 1 | Feature | `test_TC_E7_04_01_category_page_orders_by_placement_rank_then_newest` |
| TC-E7-04-02 | 1 | Feature | `test_TC_E7_04_02_without_epic_8_the_category_page_is_newest_first` |
| TC-E7-04-03 | 2 | Feature | `test_TC_E7_04_03_keyword_search_ignores_the_placement_rank` |
| TC-E7-04-04 | 3 | Feature | `test_TC_E7_04_04_hidden_category_page_answers_422` |

TC-E2-01-28 (the hidden category's own page) is TC-E7-04-04.
