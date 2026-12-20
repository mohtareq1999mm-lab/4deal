# E8-08 SEO basics

ClickUp: [E8-08 SEO basics](https://app.clickup.com/t/123nktk1192) (pulled 2026-12-20). Priority: P1. Teams: BE, FE. Sprint: sprint-9. Decision status: Confirmed.

User story: As the business, we want search engines to find our ads and categories, so that buyers can arrive from Google.

## Acceptance criteria (word for word)

1. Each ad and category page has a title and description generated automatically, and pages are rendered on the server.
2. Addresses are readable slugs, and a sitemap, refreshed daily, lists live ads and categories.
3. Paused, expired and suspended ads are not listed.
4. Contact details never appear in the public page.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-08-BE | [123nktk11g4](https://app.clickup.com/t/123nktk11g4) | Sitemap and page metadata data |
| E8-08-FE | [123nktk11g5](https://app.clickup.com/t/123nktk11g5) | Metadata and server rendering |
| E8-08-TEST | [123nktk11g6](https://app.clickup.com/t/123nktk11g6) | Sitemap contains only live ads; page source has no contact details |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-08-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D13, D14, D18, D21 in [PLAN.md](PLAN.md).

1. Ad and category responses carry `seo {title, description}`, generated from the title or name, the location and the price. Server rendering is in the frontend repo (ADR 0007).
2. Categories get the address `/categories/{id}-{slug}`, the slug from the Arabic name by the ad slug rule; a wrong or old slug still resolves by its id.
3. A daily job builds `sitemap.xml` as a sitemap index (at most 50,000 URLs per file) on the public disk, with absolute URLs from `app.frontend_url`. It lists live, visible ads and visible categories; paused, expired, suspended and hidden ads are not listed.
4. Contact details never appear in any public response.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-08-01 | 1 | Feature | `test_TC_E8_08_01_ad_and_category_responses_have_seo_title_and_description` |
| TC-E8-08-02 | 2 | Feature | `test_TC_E8_08_02_category_slug_from_the_arabic_name` |
| TC-E8-08-03 | 2 | Feature | `test_TC_E8_08_03_wrong_category_slug_resolves_by_id` |
| TC-E8-08-04 | 3 | Feature | `test_TC_E8_08_04_sitemap_lists_only_live_visible_ads_and_visible_categories` |
| TC-E8-08-05 | 3 | Feature | `test_TC_E8_08_05_sitemap_splits_at_50000_urls` |
| TC-E8-08-06 | 4 | Feature | `test_TC_E8_08_06_public_ad_responses_have_no_contact_details` |
