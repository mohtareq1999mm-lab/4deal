# E3-07 Admin moves an ad to another category

ClickUp: [E3-07 Admin moves an ad to another category](https://app.clickup.com/t/123nktk117w) (pulled 2026-12-08). Priority: P1. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stages: S2 (`CategoryUsage`), S10. Decisions: D3, D28 to D30, D42.

User story: As an Admin, I want to move an ad to the right category, so that buyers find it where it belongs.

## Acceptance criteria (word for word)

1. The Admin can change the category of a wrongly placed ad.
2. The ad stays live; values from the old category's fields are kept but hidden.
3. The owner is notified and fills in the new fields at the next edit.
4. The move is audited.

## Criteria as decided 2026-12-14

- Criterion 1: "move" means one ad changes from its leaf category to another leaf category (not the Epic 2 category-tree move). The target must accept new ads. The Admin can also move a batch: a selection of ads, or all ads of a category (every ad that is not deleted), to one target, in a queued job tracked in `ad_move_batches`.
- Criterion 2: the ad keeps its status, values, gallery and open revision. Values of fields no longer in the form stay saved and hidden; an over-limit gallery is kept.
- Criterion 3: one email for a single move; one summary email per owner for a batch. Approving an open edit after a move never changes the category back and ignores old values.
- Criterion 4: one `ad.moved` audit entry per ad; `AdMoved` after commit.
- `CategoryUsage::hasAds` is real: a category holding any non-deleted ad cannot get children, be a move target or be removed (Epic 2 D5).

## Design

- Single move: lock the target category row, `assertCanReceiveNewAd`, update `category_id`, audit, commit, then mail and event.
- Batch: the request checks the target once and creates the batch (status `queued`); `MoveAdBatch` resolves the ads (selection, or all non-deleted ads of `source_category_id` at run time), moves each in its own transaction (target checked again), records `moved` and `failed: [{ad_id, code}]`, sets `done`, then sends one summary mail per owner.
- `Modules\Ads\Support\AdCategoryUsage` is bound over `NoCategoryUsage`.

## Endpoints

Admin (guard `admin`, permission `ads.move`):

| Method and path | Body | Result |
|---|---|---|
| `POST /api/v1/admin/ads/{ad}/move` | `category_id` | The ad |
| `POST /api/v1/admin/ads/move-batches` | `target_category_id`, and `ad_ids` or `source_category_id` | 202 `{id, status}` |
| `GET /api/v1/admin/ads/move-batches/{batch}` | | `{id, status, total, moved, failed: [{ad_id, code}]}` |

## Frontend contract

```json
{"id": 4, "status": "done", "target_category": {"id": 15, "name": "فيلات"}, "total": 40, "moved": 38,
 "failed": [{"ad_id": 101, "code": "catalog.category_not_postable"}]}
```

## UI notes

Move action on the Admin ad screen with a leaf category picker; multi-select in the Admin ad list and a "Move all ads of this category" action on the category screen; a batch progress view with the failed ads listed.

## Error codes

Reused: `catalog.category_not_postable` (422), `catalog.category_has_ads` (409, Epic 2 rules now real).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-07-01 | 1 | Feature | `test_TC_E3_07_01_admin_moves_an_ad_to_another_leaf` |
| TC-E3-07-02 | 1 | Feature | `test_TC_E3_07_02_target_must_accept_new_ads` |
| TC-E3-07-03 | 2 | Feature | `test_TC_E3_07_03_ad_stays_live_and_old_values_are_kept_hidden` |
| TC-E3-07-04 | 3 | Feature | `test_TC_E3_07_04_owner_is_emailed_after_a_single_move` |
| TC-E3-07-05 | 4 | Feature | `test_TC_E3_07_05_move_is_audited_and_ad_moved_fires` |
| TC-E3-07-06 | 2 | Feature | `test_TC_E3_07_06_open_revision_is_kept_after_a_move` |
| TC-E3-07-07 | 1 | Integration | `test_TC_E3_07_07_category_usage_counts_every_non_deleted_ad` |
| TC-E3-07-08 | 1 | Feature | `test_TC_E3_07_08_location_used_by_an_ad_cannot_be_removed` |
| TC-E3-07-09 | 1 | Feature | `test_TC_E3_07_09_batch_move_of_a_selection_reports_failures` |
| TC-E3-07-10 | 1 | Integration | `test_TC_E3_07_10_batch_move_of_a_category_resolves_ads_at_run_time` |
| TC-E3-07-11 | 3 | Integration | `test_TC_E3_07_11_batch_sends_one_summary_email_per_owner_and_audits_each_ad` |
| TC-E3-07-12 | all | Feature | `test_TC_E3_07_12_move_routes_need_ads_move` |
| TC-E2-01-33 | 1 | Feature | `test_TC_E2_01_33_leaf_and_move_rules_hold_with_real_ads` |
| TC-E2-06-12 | 3 | Feature | `test_TC_E2_06_12_old_values_after_ad_move_handled_at_next_edit` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-07-BE | [123nktk11c4](https://app.clickup.com/t/123nktk11c4) | Change category, keep and hide old values, notify the owner, audit |
| E3-07-FE | [123nktk11c5](https://app.clickup.com/t/123nktk11c5) | Move action in the Admin ad screen |
| E3-07-TEST | [123nktk11c6](https://app.clickup.com/t/123nktk11c6) | Ad stays live; old values kept; new required fields requested at the next edit |
