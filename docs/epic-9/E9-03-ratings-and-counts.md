# E9-03 Ratings and counts

ClickUp: [E9-03 Ratings and counts](https://app.clickup.com/t/123nktk1195) (pulled 2026-12-20). Priority: P1. Teams: BE. Sprint: sprint-10. Decision status: Confirmed.

User story: As a visitor, I want clear rating numbers, so that I can compare ads.

## Acceptance criteria (word for word)

1. Each ad stores its number of good reviews (4 or 5 stars), its average rating and its review count.
2. An advertiser's rating is the average of the advertiser stars across the reviews of their ads.
3. The numbers update when the Admin approves a review and are sent to the search engine.
4. When an ad is deleted, its stars and reviews are removed after one month; the advertiser's stars stay as stored numbers, with no text.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E9-03-BE | [123nktk11gf](https://app.clickup.com/t/123nktk11gf) | Stored counts, updates on approval, sync to the search engine |
| E9-03-TEST | [123nktk11gg](https://app.clickup.com/t/123nktk11gg) | Counts after approve, reject and edit; the sort order follows them |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E9-03-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D9, D10, D11, D12 in [PLAN.md](PLAN.md).

1. The ad stores `review_count` (new), `good_review_count` (4 and 5 stars) and `rating_average` (Epic 7 D9 columns), from approved reviews only.
2. The advertiser rating (average and count) is computed from the approved reviews that have advertiser stars, across all the advertiser's ads, and stored per advertiser. Approved reviews on paused, expired or suspended ads still count.
3. On every approve, reject or edit, the ad numbers and the advertiser rating are recomputed in full from the approved reviews (no `+1`/`-1`), and the ad is reindexed, so the `good_reviews` sort follows them.
4. On `AdPurged` (one month after deletion, Epic 3 D15), the ad's reviews keep the advertiser id and advertiser stars; the ad id, the ad stars and the comment are cleared. The advertiser rating does not change.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E9-03-01 | 1, 3 | Integration | `test_TC_E9_03_01_counts_after_approve_reject_and_edit` |
| TC-E9-03-02 | 1 | Integration | `test_TC_E9_03_02_good_review_count_counts_only_4_and_5_stars` |
| TC-E9-03-03 | 2 | Integration | `test_TC_E9_03_03_advertiser_rating_averages_advertiser_stars_across_their_ads` |
| TC-E9-03-04 | 2 | Integration | `test_TC_E9_03_04_reviews_without_advertiser_stars_do_not_count_for_the_advertiser` |
| TC-E9-03-05 | 3 | Feature | `test_TC_E9_03_05_the_good_reviews_sort_follows_the_counts` |
| TC-E9-03-06 | 3 | Integration | `test_TC_E9_03_06_approval_reindexes_the_ad` |
| TC-E9-03-07 | 4 | Integration | `test_TC_E9_03_07_purge_clears_ad_stars_and_text_and_keeps_advertiser_stars` |
| TC-E9-03-08 | 2 | Integration | `test_TC_E9_03_08_approved_reviews_on_suspended_ads_still_count_for_the_advertiser` |
