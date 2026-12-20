# E7-06 Ad card

ClickUp: [E7-06 Ad card](https://app.clickup.com/t/123nktk118t) (pulled 2026-12-20). Priority: P0. Teams: FE, UI. Sprint: sprint-8. Decision status: Confirmed.

GitHub: card data in #102. Spec #99.

User story: As a visitor, I want a clear card for each ad, so that I can compare quickly.

## Acceptance criteria (word for word)

1. The card is fixed and not configurable per field: first image, title, location and time since posting.
2. The card shows the price when the ad has one, and two badges: Featured (paid ads) and New (posted less than 24 hours ago).

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-06-FE | [123nktk11f4](https://app.clickup.com/t/123nktk11f4) | Ad card component |
| E7-06-UI | [123nktk11f5](https://app.clickup.com/t/123nktk11f5) | Card design in both languages |
| E7-06-TEST | [123nktk11f6](https://app.clickup.com/t/123nktk11f6) | Ads without a price or image; long Arabic titles |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-06-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D10, D11 in [PLAN.md](PLAN.md). The card itself is built in the frontend; the backend gives the data.

1. Each search result carries `id`, `path`, `title`, `price` (null when none), the first gallery image URL (null when none), the area and governorate names in the reader's language, `published_at`, `is_featured` and `is_new`. Never contact details.
2. `is_featured`: the ad is published under a subscription. `is_new`: `published_at` less than 24 hours ago.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-06-01 | 1 | Feature | `test_TC_E7_06_01_result_has_card_fields_and_nulls_for_missing_price_or_image` |
| TC-E7-06-02 | 1 | Feature | `test_TC_E7_06_02_long_arabic_title_and_location_names_in_the_reader_language` |
| TC-E7-06-03 | 2 | Feature | `test_TC_E7_06_03_featured_and_new_badges_follow_subscription_and_24_hours` |
