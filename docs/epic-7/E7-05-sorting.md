# E7-05 Sorting

ClickUp: [E7-05 Sorting](https://app.clickup.com/t/123nktk118r) (pulled 2026-12-20). Priority: P0. Teams: BE, FE. Sprint: sprint-8. Decision status: Confirmed.

GitHub: #104 (sorting); review columns in #100. Spec #99.

User story: As a visitor, I want to sort results, so that I see the best ones first.

## Acceptance criteria (word for word)

1. Sorting by most good reviews counts reviews with 4 or 5 stars, and ties go to the higher average rating.
2. Sorting offers newest, lowest price, highest price and featured first; ads without a price come last when sorting by price.
3. Review counts are stored on the ad and sent to the search engine (Epic 9). (See docs/epic-9/PLAN.md D9.)

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-05-BE | [123nktk11f1](https://app.clickup.com/t/123nktk11f1) | Sort options in the search engine, review counts on the ad |
| E7-05-FE | [123nktk11f2](https://app.clickup.com/t/123nktk11f2) | Sort control |
| E7-05-TEST | [123nktk11f3](https://app.clickup.com/t/123nktk11f3) | One 5-star review does not beat many good reviews; ties use the average |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-05-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D9, D10, D19 in [PLAN.md](PLAN.md).

1. `sort` takes `relevance`, `category`, `newest`, `price_asc`, `price_desc`, `featured`, `good_reviews`; an unknown value is 422.
2. `good_reviews`: `good_review_count` (4 and 5 star reviews) descending, then `rating_average` descending, then newest.
3. `price_asc` and `price_desc`: ads without a price come last in both.
4. `featured`: ads under a subscription first, then newest. `newest`: `published_at` descending (a renewal or a move into a package counts as new, D19).
5. New columns `ads.good_review_count` and `ads.rating_average`, 0 now, are in the index; Epic 9 updates them and the ad is reindexed (Epic 9 D9).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-05-01 | 2 | Feature | `test_TC_E7_05_01_one_five_star_review_does_not_beat_many_good_reviews_and_ties_use_the_average` |
| TC-E7-05-02 | 3 | Feature | `test_TC_E7_05_02_ads_without_a_price_come_last_in_both_price_sorts` |
| TC-E7-05-03 | 4 | Feature | `test_TC_E7_05_03_featured_first_then_newest` |
| TC-E7-05-04 | 4 | Feature | `test_TC_E7_05_04_newest_follows_published_at_including_renewals` |
| TC-E7-05-05 | 1 | Feature | `test_TC_E7_05_05_unknown_sort_answers_422` |
| TC-E7-05-06 | 5 | Integration | `test_TC_E7_05_06_review_counts_are_stored_on_the_ad_and_indexed` |
