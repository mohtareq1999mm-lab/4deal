# E7-02 Keyword search

ClickUp: [E7-02 Keyword search](https://app.clickup.com/t/123nktk118n) (pulled 2026-12-20). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-7. Decision status: Confirmed.

GitHub: #102 (search endpoint, 503 and alerts); normalizer in #100. Spec #99.

User story: As a visitor, I want to search by a word, so that I find what I need.

## Acceptance criteria (word for word)

1. Search matches the title, description and field values, in Arabic and English.
2. Arabic variants count as the same letter: alef forms, taa marbuta and haa, yaa and alef maqsura, and diacritics.
3. Results are ordered by how well they match the word.
4. The engine is chosen after testing the candidates on real Arabic ads.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E7-02-BE | [123nktk11ep](https://app.clickup.com/t/123nktk11ep) | Search endpoint, Arabic normalization settings, engine comparison on real data |
| E7-02-FE | [123nktk11eq](https://app.clickup.com/t/123nktk11eq) | Search box and results page |
| E7-02-UI | [123nktk11er](https://app.clickup.com/t/123nktk11er) | Search and results design |
| E7-02-TEST | [123nktk11et](https://app.clickup.com/t/123nktk11et) | Spelling variants such as احمد and أحمد, مدرسة and مدرسه, علي and على return the same ads |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E7-02-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D1, D2, D6, D11, D20, D21 in [PLAN.md](PLAN.md).

1. `GET /api/v1/ads?q=...` (no login, `api` limit) searches the title, description and field values (option names in Arabic and English) of visible ads. Paged (`page`, `per_page` max 100), standard envelope.
2. One shared normalizer for the index and the query: أ إ آ to ا, ة to ه, ى to ي, diacritics and tatweel removed, ٠ to ٩ and ۰ to ۹ to 0 to 9. Also applied to price and number-filter inputs.
3. With a word the default order is relevance.
4. Meilisearch is proven on a test set of real Arabic ad samples covering every spelling and digit case.
5. Each result carries the card data of D11 and never contact details.
6. When the engine is down: 503 `search.unavailable`, a message in the reader's language ("Search is unavailable right now. Please try again shortly."), `Retry-After: 30`, within about 2 seconds. The ad page, accounts, payments and ad saves keep working.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E7-02-01 | 1 | Feature | `test_TC_E7_02_01_search_matches_title_description_and_field_values_in_both_languages` |
| TC-E7-02-02 | 2 | Unit | `test_TC_E7_02_02_normalizer_folds_alef_forms_taa_marbuta_alef_maqsura_diacritics_and_tatweel` |
| TC-E7-02-03 | 2 | Unit | `test_TC_E7_02_03_normalizer_turns_arabic_indic_and_eastern_digits_into_western_digits` |
| TC-E7-02-04 | 2, 4 | Feature | `test_TC_E7_02_04_spelling_variants_return_the_same_ads_on_real_arabic_samples` |
| TC-E7-02-05 | 3 | Feature | `test_TC_E7_02_05_results_are_ordered_by_relevance` |
| TC-E7-02-06 | 5 | Feature | `test_TC_E7_02_06_results_carry_card_data_and_no_contact_details` |
| TC-E7-02-07 | 6 | Feature | `test_TC_E7_02_07_search_answers_503_with_retry_after_when_the_engine_is_down` |
| TC-E7-02-08 | 6 | Feature | `test_TC_E7_02_08_ad_page_account_and_payments_work_while_search_is_down` |
| TC-E7-02-10 | 6 | Feature | `test_TC_E7_02_10_a_lost_index_answers_503_but_an_empty_index_answers_an_empty_page` |
