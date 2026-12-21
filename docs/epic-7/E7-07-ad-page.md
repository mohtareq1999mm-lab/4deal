# E7-07 Ad page

ClickUp: [E7-07 Ad page](https://app.clickup.com/t/123nktk118u) (pulled 2026-12-20). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-8. Decision status: Confirmed.

GitHub: #105 (ad page additions), #101 (hidden rule). Spec #99.

User story: As a visitor, I want a full ad page, so that I can judge the ad before contacting.

## Acceptance criteria (word for word)

1. The page shows the category's fields with their labels, images and video, the location, the contact box and the rating box.
2. The rating box shows the ad's stars and the advertiser's stars; there is no public advertiser page in Release 1. (Filled by Epic 9: docs/epic-9/PLAN.md D12.)
3. Related ads appear on the page (Epic 8).
4. The page is rendered on the server so search engines can read it.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-07-BE | [123nktk11f7](https://app.clickup.com/t/123nktk11f7) | Ad page data without contact details for visitors |
| E7-07-FE | [123nktk11f8](https://app.clickup.com/t/123nktk11f8) | Ad page with server rendering |
| E7-07-UI | [123nktk11f9](https://app.clickup.com/t/123nktk11f9) | Ad page design |
| E7-07-TEST | [123nktk11fa](https://app.clickup.com/t/123nktk11fa) | Page content in both languages; contact absent from the page source for logged-out visitors |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-07-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D10, D12, D13, D14 in [PLAN.md](PLAN.md).

1. `GET /api/v1/ads/{ad}` keeps its fields (labelled values, gallery, media, location, contact flags) and adds `is_featured`, `rating` (`ad_stars`, `advertiser_stars`, both null until Epic 9; Epic 9 D12 adds the counts) and `related_ads` (empty until Epic 8; Epic 8 D11 fills it with up to 6 ad cards).
2. The page needs no login and never carries phone or WhatsApp numbers; numbers come only from the signed-in contact reveal.
3. An ad in a hidden category (or under a hidden ancestor) or in a hidden area (or governorate) answers 404 to visitors, also for the contact reveal (D14). The owner still sees it in their own list.
4. Server-side rendering is done by the frontend repo; the backend gives the data in the reader's language.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-07-01 | 1 | Feature | `test_TC_E7_07_01_ad_page_has_featured_rating_box_and_related_ads_keys` |
| TC-E7-07-02 | 1, 4 | Feature | `test_TC_E7_07_02_ad_page_labels_follow_the_reader_language` |
| TC-E7-07-03 | 2 | Feature | `test_TC_E7_07_03_ad_page_never_carries_contact_numbers_for_visitors` |
| TC-E7-07-04 | 3 | Feature | `test_TC_E7_07_04_ad_in_hidden_category_or_area_answers_404_to_visitors_and_contact_reveal` |
| TC-E7-07-05 | 3 | Feature | `test_TC_E7_07_05_owner_still_sees_an_ad_in_a_hidden_category_in_their_list` |

TC-E2-01-32 (the ad page of a hidden category) is rewritten as TC-E7-07-04 (D18).
