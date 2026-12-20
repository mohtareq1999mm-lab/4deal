# E2-01 Manage categories

ClickUp: [E2-01 Manage categories](https://app.clickup.com/t/123nktk117f) (read 2026-12-06). Stage: S4. Decisions: D3 to D13 (PLAN.md), ADR 0010.

User story: As an Admin, I want many levels category tree (forked), so that ads are organized.

## Acceptance criteria (word for word)

1. Categories have two levels: main and sub.
2. Names are Arabic (required) and English (optional). Each category has an image, uploaded by the Admin to file storage and shown on the home page categories section and in category lists.
3. The Admin can create, edit, reorder and hide categories.
4. A category that has ads can be hidden but not removed.

**Decision 2026-12-06 (replaces criterion 1):** the tree has as many levels as the Admin needs, limited only by `catalog.max_depth` (default no limit). Ads go only in a leaf category that has a parent; a main category never holds ads, even with no children. A category with ads cannot get children, cannot be a move target, cannot be moved to the top and cannot be removed; ads are never reassigned automatically. ClickUp criterion 1 was updated to this on 2026-12-07; the text above is the original wording.

**Decisions 2026-12-06 on hiding and moving (PLAN.md D7, D8):**

Hiding:
- A hidden category leaves the public tree, cannot be picked for a new ad, and its own public page returns 404 (E7-04). Hiding a category hides its whole subtree.
- Hiding writes nothing to ads. Existing ads (live, paused, rejected or pending review when it was hidden) keep their state and expire on their normal date; pending ads can be approved; owners can edit (keeping the category), pause, resume and resubmit, and still see the ad in their own list. Renewing or republishing an expired ad there is refused.
- Changed by Epic 7 D14 (2026-12-20), replacing the earlier rule that live ads stay visible: an ad in a hidden category (or under a hidden ancestor) is not shown to visitors at all: not in search or listings, and its ad page answers 404. Hiding a category that holds live ads first warns the Admin with the number of affected ads (Epic 7 D17). Hiding and showing reindex the affected ads.
- The Admin still sees and manages hidden categories.

Moving:
- The whole subtree moves with the category; parent-child links inside it stay the same. Ads keep their categories.
- Refused when: the target is inside the moved subtree or is the category itself (422 `catalog.invalid_parent`); the target holds ads (409 `catalog.category_has_ads`); the move is to the top and the moved category holds ads (409 `catalog.category_has_ads`); the deepest category would pass `max_depth` (422 `catalog.max_depth_exceeded`); a visible field in the subtree has the same Arabic label as a visible field of the new ancestors (422 `catalog.label_taken`, clashing labels in `errors.labels`; system Images fields not compared).
- After the move the subtree inherits the new ancestors' fields (E2-05); values of fields no longer inherited stay saved and hidden; new required fields and new gallery limits are asked at the owner's next edit (E2-06).
- One move gives one database change, one cache clear after commit, one audit entry `category.moved` (old parent, new parent, subtree ids) and one `CategorySubtreeMoved` event after commit (Epic 7 reindexes).

## Endpoints

Admin (guard `admin`, permission `categories.manage`):

| Method and path | Body | Result |
|---|---|---|
| `GET /api/v1/admin/categories` | | Whole tree, hidden ones included |
| `GET /api/v1/admin/categories/{category}` | | One category |
| `POST /api/v1/admin/categories` | multipart: `name[ar]` (required), `name[en]`, `parent_id` (nullable), `image` (required) | 201, the category |
| `PATCH /api/v1/admin/categories/{category}` | JSON: `name[ar]`, `name[en]` | The category |
| `POST /api/v1/admin/categories/{category}/image` | multipart: `image` | The category |
| `POST /api/v1/admin/categories/{category}/move` | `parent_id` (nullable = top) | The category |
| `PUT /api/v1/admin/categories/reorder` | `parent_id` (nullable), `ids` (all sibling ids, new order) | 204 |
| `POST /api/v1/admin/categories/{category}/hide` | | The category |
| `POST /api/v1/admin/categories/{category}/show` | | The category |
| `DELETE /api/v1/admin/categories/{category}` | | 204 |

Public:

| Method and path | Result |
|---|---|
| `GET /api/v1/categories` | Visible tree (hidden categories and everything under them left out) |

Rules: image JPG, PNG or WebP by content, max 2 MB, on the `media` disk. Creating a main category also creates its system Images field (E2-04). A new child under a category with ads, or removing a category with ads: 409 `catalog.category_has_ads`. Removing a category with children: 409 `catalog.category_has_children`. Deeper than `max_depth` on create: 422 `catalog.max_depth_exceeded`. Move rules: see "Moving" above. `ids` in reorder must be exactly the current children of `parent_id`, else 422 `validation.failed`. Every write is audited and clears the tree cache after commit.

## Frontend contract

Category node (admin and public):

```json
{
  "id": 12,
  "parent_id": 3,
  "name": {"ar": "شقق", "en": "Apartments"},
  "image_url": "https://media.example.com/categories/7f1c.webp",
  "position": 2,
  "is_hidden": false,
  "is_hidden_by_parent": false,
  "can_hold_ads": true,
  "depth": 2,
  "children": []
}
```

- `name` is returned with both languages in admin responses; public responses return `name` as a string in the request language (`Accept-Language`, English falls back to Arabic).
- `is_hidden` and `is_hidden_by_parent` are admin-only. Public responses never contain hidden nodes.
- `can_hold_ads` is true only for a visible leaf with a parent. The new-ad category picker must offer only these categories. Editing an existing ad keeps its category even when that category is hidden.
- Move refused for a label clash:
  ```json
  {"success": false, "code": "catalog.label_taken", "message": "...", "errors": {"labels": ["المساحة", "عدد الغرف"]}, "request_id": "..."}
  ```
- Errors: `validation.failed` (with `errors.name.ar`, `errors.image`), `catalog.category_has_ads`, `catalog.category_has_children`, `catalog.invalid_parent`, `catalog.max_depth_exceeded`, `catalog.label_taken`, `auth.forbidden`, `http.not_found`.

## UI notes

- Admin tree screen: expandable tree of any depth, drag to reorder siblings, drag or "move to" to change parent, image thumbnail per node, hidden nodes greyed with a "hidden" tag, nodes hidden by a parent marked "hidden by parent".
- Create and edit form: Arabic name (required), English name (optional), parent picker, image upload with preview (JPG, PNG, WebP, 2 MB).
- Remove button disabled with a reason when the node has children or ads; the 409 message is shown if the server refuses.
- Move dialog: the target picker leaves out the node's own subtree; on 409 or 422 show the message, and for `catalog.label_taken` list `errors.labels` so the Admin can rename them first. Warn before moving that the subtree's inherited fields will change.
- Hide confirmation says that existing ads stay live until they expire and that no new ads can be posted there.
- Public: home page categories section and category lists show the image and the name in the current language.

## Error codes (new)

`catalog.category_has_ads` (409), `catalog.category_has_children` (409), `catalog.invalid_parent` (422), `catalog.max_depth_exceeded` (422). Arabic and English messages.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-01-01 | 1 (decision) | Feature | `test_TC_E2_01_01_categories_nest_to_any_depth_up_to_max_depth` |
| TC-E2-01-02 | 2 | Feature | `test_TC_E2_01_02_arabic_name_and_image_are_required` |
| TC-E2-01-03 | 2 | Feature | `test_TC_E2_01_03_image_is_checked_by_content_and_size_and_stored_on_media_disk` |
| TC-E2-01-04 | 2 | Feature | `test_TC_E2_01_04_public_tree_returns_names_in_request_language_with_fallback` |
| TC-E2-01-05 | 3 | Feature | `test_TC_E2_01_05_admin_creates_edits_and_replaces_image` |
| TC-E2-01-06 | 3 | Feature | `test_TC_E2_01_06_reorder_needs_the_exact_sibling_list` |
| TC-E2-01-07 | 3 | Feature | `test_TC_E2_01_07_hidden_category_and_its_subtree_leave_the_public_tree` |
| TC-E2-01-08 | 3 | Feature | `test_TC_E2_01_08_move_refuses_own_subtree_and_category_with_ads` |
| TC-E2-01-09 | 4 | Feature | `test_TC_E2_01_09_category_with_ads_can_be_hidden_but_not_removed` |
| TC-E2-01-10 | 4 | Feature | `test_TC_E2_01_10_category_with_children_cannot_be_removed` |
| TC-E2-01-11 | decision | Feature | `test_TC_E2_01_11_category_with_ads_cannot_get_children` |
| TC-E2-01-12 | decision | Unit | `test_TC_E2_01_12_only_leaf_subcategories_can_hold_ads` |
| TC-E2-01-13 | all | Feature | `test_TC_E2_01_13_every_write_is_audited_and_needs_categories_manage` |
| TC-E2-01-14 | all | Acceptance | `test_TC_E2_01_14_admin_builds_a_three_level_tree_and_the_public_sees_it` |
| TC-E2-01-15 | 2 | manual | Home page and category lists show the image (FE) |
| TC-E2-01-16 | hide | Feature | `test_TC_E2_01_16_hiding_a_category_with_descendants_hides_the_whole_subtree` |
| TC-E2-01-17 | hide | Feature | `test_TC_E2_01_17_hiding_writes_nothing_to_ads` (fake `CategoryUsage` and a fake ad store that must receive no call) |
| TC-E2-01-18 | hide | Unit | `test_TC_E2_01_18_hidden_leaf_refuses_new_ads_but_keeps_existing_ones` (`assertCanReceiveNewAd` vs `assertCanKeepAd`) |
| TC-E2-01-19 | move | Feature | `test_TC_E2_01_19_moving_a_subcategory_moves_three_levels_below_it` |
| TC-E2-01-20 | move | Feature | `test_TC_E2_01_20_descendant_links_are_unchanged_after_a_move` |
| TC-E2-01-21 | move | Feature | `test_TC_E2_01_21_circular_moves_are_refused` (into itself, into a child, into a grandchild) |
| TC-E2-01-22 | move | Feature | `test_TC_E2_01_22_move_past_max_depth_counts_the_deepest_descendant` |
| TC-E2-01-23 | move | Feature | `test_TC_E2_01_23_category_with_ads_cannot_move_to_the_top` |
| TC-E2-01-24 | move | Feature | `test_TC_E2_01_24_move_with_a_label_clash_is_refused_with_the_labels` |
| TC-E2-01-25 | move | Feature | `test_TC_E2_01_25_move_writes_one_audit_entry_clears_the_cache_and_dispatches_one_event` |
| TC-E2-01-26 | move | Feature | `test_TC_E2_01_26_moving_under_a_hidden_parent_hides_the_subtree` |
| TC-E2-01-27 | hide | Epic 7 | Live ads under a hidden category do not appear in search or in visible parent listings, and their direct URL answers 404 to visitors; the owner still sees them (E7-01, E7-07; changed by Epic 7 D14) |
| TC-E2-01-28 | hide | Epic 7 | The hidden category's own public page returns 404 (E7-04) |
| TC-E2-01-29 | hide | Epic 4 | A live ad under a hidden category expires on its normal date and then disappears (E4-08) |
| TC-E2-01-30 | hide | Epic 3 | A pending ad in a category hidden after it was submitted is approved and goes live (E3-02) |
| TC-E2-01-31 | hide | Epic 3 | Owner edits, pauses, resumes and resubmits an ad in a hidden category; resubmitting an expired ad is refused (E3-04, E3-05, E3-06, E3-03) |
| TC-E2-01-32 | hide | Epic 3, changed in Epic 7 | The ad page of a live ad in a hidden category answers 404 to visitors (was: shows the real name of the hidden category; changed by Epic 7 D14) |
| TC-E2-01-33 | move | Epic 3 | With the real `CategoryUsage`, D5 and the move rules hold against real ads (E3-07) |
| TC-E2-01-34 | move | Epic 7 | After `CategorySubtreeMoved`, the ads of the subtree are reindexed with their new ancestor ids |

"Has ads" is faked by binding a test `CategoryUsage`. Cases marked Epic 3 or Epic 7 need real ads, search or expiry; those epics automate them (PLAN.md D33).

## Changed by Epic 8 (2026-12-20)

- Categories get the address `/categories/{id}-{slug}`, the slug made from the Arabic name by the ad slug rule; a wrong or old slug still resolves by its id. Category responses gain `seo {title, description}` (Epic 8 D14, D18).
- Ads in a hidden category leave the top-of-category queue (Epic 8 D1).
