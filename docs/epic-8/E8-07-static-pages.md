# E8-07 Static pages

ClickUp: [E8-07 Static pages](https://app.clickup.com/t/123nktk1191) (pulled 2026-12-20). Priority: P1. Teams: BE, FE, UI. Sprint: sprint-9. Decision status: Confirmed.

User story: As an Admin, I want to manage pages such as About, Contact, Terms, Privacy and FAQ, so that I can update them without a developer.

## Acceptance criteria (word for word)

1. The Admin creates, edits and publishes pages in Arabic (required) and English (optional); the Admin edits the content only, not the page structure.
2. Terms and Privacy keep versions, and a user's acceptance stores the version (E1-01); other pages keep no versions.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E8-07-BE | [123nktk11g0](https://app.clickup.com/t/123nktk11g0) | Pages with versions |
| E8-07-FE | [123nktk11g1](https://app.clickup.com/t/123nktk11g1) | Page screens and Admin editor |
| E8-07-UI | [123nktk11g2](https://app.clickup.com/t/123nktk11g2) | Page layouts |
| E8-07-TEST | [123nktk11g3](https://app.clickup.com/t/123nktk11g3) | A new terms version is recorded for new acceptances |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E8-07-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D12, D15, D20, D23, D24 in [PLAN.md](PLAN.md).

1. Fixed pages About, Contact and FAQ, seeded; no new keys. With `pages.edit` the Admin saves a draft; with `pages.publish` the Admin publishes it. One draft and one published copy, no history. Arabic required, English optional.
2. Content is Markdown rendered safe (`html_input: strip`, `allow_unsafe_links: false`); scripts, raw HTML and `javascript:` links never reach the output (D15).
3. `GET /api/v1/pages/{key}` (no login) returns the published copy.
4. Terms and Privacy stay in the versioned legal documents (Epic 1); the Admin page list shows all five; a new terms version is recorded for new acceptances.
5. The content manager role gets `home.edit`, `pages.edit`, `pages.publish`: by `permissions:sync` only in the run that first creates them, and by `AuthorizationSeeder`. A missing role is skipped with a warning on screen and in the log; the command still succeeds (D23, D24).
6. Every publish writes an audit entry.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E8-07-01 | 1 | Feature | `test_TC_E8_07_01_admin_saves_a_draft_and_publishes_a_page` |
| TC-E8-07-02 | 1 | Feature | `test_TC_E8_07_02_unknown_page_key_is_404` |
| TC-E8-07-03 | 1 | Feature | `test_TC_E8_07_03_draft_and_publish_need_their_permissions` |
| TC-E8-07-04 | 2 | Feature | `test_TC_E8_07_04_scripts_raw_html_and_unsafe_links_are_removed` |
| TC-E8-07-05 | 3 | Feature | `test_TC_E8_07_05_public_page_shows_the_published_copy_only` |
| TC-E8-07-06 | 4 | Feature | `test_TC_E8_07_06_admin_page_list_shows_all_five` |
| TC-E8-07-07 | 4 | Feature | `test_TC_E8_07_07_new_terms_version_is_recorded_for_new_acceptances` |
| TC-E8-07-08 | 5 | Feature | `test_TC_E8_07_08_sync_grants_content_manager_on_first_creation_only` |
| TC-E8-07-09 | 5 | Feature | `test_TC_E8_07_09_sync_warns_and_succeeds_when_the_role_is_missing` |
| TC-E8-07-10 | 6 | Feature | `test_TC_E8_07_10_publish_is_audited` |
