# E8-03 Home page sections

ClickUp: [E8-03 Home page sections](https://app.clickup.com/t/123nktk118x) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-9. Decision status: Confirmed.

User story: As an Admin, I want to build the home page from sections, so that I control what visitors see first.

## Acceptance criteria (word for word)

1. Section types are banner, categories, paid ads slider and text block; the Admin adds, hides and reorders sections of these four types.
2. The Admin sets the order and the visible period of each section.
3. Text is Arabic (required) and English (optional).
4. Changes show without a new release.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-03-BE | [123nktk11fh](https://app.clickup.com/t/123nktk11fh) | Sections API with order and visible period |
| E8-03-FE | [123nktk11fj](https://app.clickup.com/t/123nktk11fj) | Home page built from sections; Admin screen |
| E8-03-UI | [123nktk11fk](https://app.clickup.com/t/123nktk11fk) | Section designs |
| E8-03-TEST | [123nktk11fm](https://app.clickup.com/t/123nktk11fm) | Section order and visible period, in both languages |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-03-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D9, D10, D15, D19, D20, D22 in [PLAN.md](PLAN.md).

1. With `home.edit`, the Admin adds, edits, hides, reorders and deletes sections of four types: banner (one image uploaded as kind `banner`, optional link, Arabic and English alt text), categories (main categories picked and ordered), paid ads slider (a title; at most one such section), text block (Markdown, D15).
2. Each section has an order and an optional start and end, to the hour, Cairo time.
3. Text is Arabic (required) and English (optional, falls back to Arabic).
4. `GET /api/v1/home` (no login) returns the visible sections in order; the cache is cleared on every change and expires every 5 minutes (D22).
5. Every section change writes an audit entry.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-03-01 | 1 | Feature | `test_TC_E8_03_01_admin_creates_each_section_type` |
| TC-E8-03-02 | 1 | Feature | `test_TC_E8_03_02_second_paid_ads_slider_section_is_refused` |
| TC-E8-03-03 | 1 | Feature | `test_TC_E8_03_03_sections_need_home_edit` |
| TC-E8-03-04 | 2 | Feature | `test_TC_E8_03_04_home_shows_sections_in_order_inside_their_period` |
| TC-E8-03-05 | 2 | Feature | `test_TC_E8_03_05_hidden_or_out_of_period_sections_are_not_shown` |
| TC-E8-03-06 | 3 | Feature | `test_TC_E8_03_06_arabic_required_english_falls_back` |
| TC-E8-03-07 | 4 | Feature | `test_TC_E8_03_07_change_clears_the_home_cache` |
| TC-E8-03-08 | 1 | Feature | `test_TC_E8_03_08_text_block_markdown_is_rendered_safe` |
| TC-E8-03-09 | 5 | Feature | `test_TC_E8_03_09_section_changes_are_audited` |
