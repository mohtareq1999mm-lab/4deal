# E9-01 Review an ad and its advertiser

ClickUp: [E9-01 Review an ad and its advertiser](https://app.clickup.com/t/123nktk1193) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-9. Decision status: Confirmed.

User story: As a buyer who contacted an advertiser, I want to rate the ad and the advertiser, so that others can trust what they see.

## Acceptance criteria (word for word)

1. Only a user who pressed "show number" on that ad can review it, and the owner cannot review their own ad.
2. The form has stars for the ad (1 to 5, required), stars for the advertiser (1 to 5, optional) and an optional comment.
3. Each user can leave one review per ad.
4. The advertiser's rating shows in a small box on the ad page; there is no public advertiser page in Release 1.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E9-01-BE | [123nktk11g7](https://app.clickup.com/t/123nktk11g7) | Review rules, eligibility from the contact events |
| E9-01-FE | [123nktk11g8](https://app.clickup.com/t/123nktk11g8) | Review form on the ad page |
| E9-01-UI | [123nktk11g9](https://app.clickup.com/t/123nktk11g9) | Review form and rating box design |
| E9-01-TEST | [123nktk11ga](https://app.clickup.com/t/123nktk11ga) | A user who never revealed the number cannot review; a second review is refused; the owner ... |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E9-01-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D2, D3, D4, D5, D12, D13, D14, D21 in [PLAN.md](PLAN.md).

1. A user may review an ad only if they have a `reveal` contact event on that ad (at any time); otherwise 403 `reviews.not_eligible`. The owner gets 403 `reviews.own_ad`. A reveal is not proof of a purchase; moderation (E9-02) is the only protection.
2. Ad stars 1 to 5 (required), advertiser stars 1 to 5 (optional), comment optional, plain text, at most 1000 characters.
3. One review per user per ad; a second create is 409 `reviews.already_exists`. The reviewer edits it instead (any edit goes back to pending, D5); there is no delete.
4. Published, expired and paused ads accept a review; suspended and deleted ads answer 409 `ads.invalid_state`.
5. A new review is pending (E9-02).
6. The ad page `rating` box is `{ad_stars, ad_review_count, advertiser_stars, advertiser_review_count}`; stars are null when their count is 0. No public advertiser page.
7. `GET /api/v1/ads/{ad}/reviews` lists approved reviews of a public ad: stars, comment, the reviewer's first name only, date. Paginated, no login.
8. `GET /api/v1/ads/{ad}/my-review` returns the caller's review in any status with the rejection reason; 404 when there is none.
9. No extra rate limit beyond the general API limiter.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `POST /api/v1/ads/{ad}/reviews` | `api` | 201, the caller's review, `pending` |
| `PUT /api/v1/ads/{ad}/my-review` | `api` | The caller's review, `pending` |
| `GET /api/v1/ads/{ad}/my-review` | `api` | The caller's review with status and rejection reason |
| `GET /api/v1/ads/{ad}/reviews` | none | Approved reviews, paginated |

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E9-01-01 | 1 | Feature | `test_TC_E9_01_01_user_who_never_revealed_the_number_cannot_review` |
| TC-E9-01-02 | 1 | Feature | `test_TC_E9_01_02_user_with_a_reveal_can_review` |
| TC-E9-01-03 | 1 | Feature | `test_TC_E9_01_03_owner_cannot_review_their_own_ad` |
| TC-E9-01-04 | 2 | Feature | `test_TC_E9_01_04_ad_stars_required_advertiser_stars_and_comment_optional_and_bounded` |
| TC-E9-01-05 | 3 | Feature | `test_TC_E9_01_05_second_review_is_refused` |
| TC-E9-01-06 | 4 | Feature | `test_TC_E9_01_06_expired_and_paused_ads_accept_suspended_and_deleted_refuse` |
| TC-E9-01-07 | 5 | Feature | `test_TC_E9_01_07_new_review_is_pending_and_not_shown` |
| TC-E9-01-08 | 6 | Feature | `test_TC_E9_01_08_rating_box_shows_counts_and_null_stars_without_reviews` |
| TC-E9-01-09 | 7 | Feature | `test_TC_E9_01_09_public_list_shows_approved_reviews_with_first_name_only` |
| TC-E9-01-10 | 8 | Feature | `test_TC_E9_01_10_my_review_shows_status_and_reason_and_404_when_none` |
| TC-E9-01-11 | 3 | Feature | `test_TC_E9_01_11_reviewer_has_no_delete` |
