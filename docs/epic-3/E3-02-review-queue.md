# E3-02 Review queue

ClickUp: [E3-02 Review queue](https://app.clickup.com/t/123nktk117q) (pulled 2026-12-08). Priority: P0. Teams: BE, FE. Sprint: sprint-3. Decision status: Confirmed. Stages: S5 (new ads), S7 (revisions). Decisions: D3, D9, D24, D25, D40, D41.

User story: As an Admin, I want to approve or reject ads, so that only good content goes live.

## Acceptance criteria (word for word)

1. The queue lists pending ads and pending edits, with filters.
2. Approving makes the ad live; rejecting needs a reason that the owner sees.
3. Both actions are audited and notify the owner.
4. A rejected ad returns the allowance it used.

## Criteria as decided 2026-12-14

- Criterion 1: one list of pending ads and open revisions (types `new`, `resubmit`, `edit`, `replace`, `correction`), oldest first, with filters for type, category (with descendants), governorate or area, and submission date.
- Criterion 2: approving a new ad sets `published_at` and `expires_at` and makes it live. Approving a revision applies it (E3-04). The reason is required on reject and is shown to the owner.
- Criterion 3: audit entries `ad.approved` and `ad.rejected` inside the transaction; a queued email to the owner and `AdApproved` or `AdRejected` after commit.
- Criterion 4: rejecting an ad that was never approved frees its slot. Rejecting a revision frees nothing (the ad keeps its slot).

## Design

- Approve and reject act on what is pending for the ad: the pending ad itself, or its one open revision. Nothing pending gives 409 `ads.invalid_state`.
- Approving a pending ad: lock the category row, `assertCanKeepAd` (a pending ad in a category hidden after submission is approved normally), `published_at` = now, `expires_at` = end of the Cairo day of now plus `free_ad_duration_days`, status `live`.
- The Admin ad view shows the approved version and, for a revision, the proposed data with a diff.
- Admin list `GET /api/v1/admin/ads` (filters: status, category, area, user) is the screen from which E3-07 and E3-08 act.

## Endpoints

Admin (guard `admin`):

| Method and path | Permission | Body | Result |
|---|---|---|---|
| `GET /api/v1/admin/ads/review-queue` | `ads.review` | `type`, `category_id`, `governorate_id`, `area_id`, `submitted_from`, `submitted_to` | Paginated queue items, oldest first |
| `GET /api/v1/admin/ads` | `ads.review` | `status`, `category_id`, `area_id`, `user_id` | Paginated ads |
| `GET /api/v1/admin/ads/{ad}` | `ads.review` | | Ad with open revision and diff |
| `POST /api/v1/admin/ads/{ad}/approve` | `ads.review` | | The ad |
| `POST /api/v1/admin/ads/{ad}/reject` | `ads.review` | `reason` (required, up to 1000) | The ad |

## Frontend contract

```json
{"ad_id": 123, "type": "edit", "submitted_at": "2026-12-20T10:00:00+02:00",
 "owner": {"id": 7, "name": "..."}, "category": {"id": 12, "name": "شقق"},
 "current": {"title": "شقة للإيجار", "price": 9000},
 "proposed": {"title": "شقة مفروشة للإيجار", "price": 9500},
 "changed": ["title", "price"]}
```

## UI notes

Queue screen with filter bar (type, category tree picker, governorate and area, date range), item cards showing type and age, a detail view with the diff highlighted, Approve and Reject buttons; Reject opens a required reason box.

## Error codes (new)

`ads.invalid_state` (409). Reused: `catalog.category_not_postable` (422).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-02-01 | 1 | Feature | `test_TC_E3_02_01_queue_lists_pending_ads_and_open_revisions_oldest_first` |
| TC-E3-02-02 | 1 | Feature | `test_TC_E3_02_02_queue_filters_by_type_category_area_and_date` |
| TC-E3-02-03 | 2 | Feature | `test_TC_E3_02_03_approving_a_new_ad_makes_it_live_with_dates` |
| TC-E3-02-04 | 2 | Feature | `test_TC_E3_02_04_reject_needs_a_reason_the_owner_sees` |
| TC-E3-02-05 | 3 | Feature | `test_TC_E3_02_05_approve_and_reject_are_audited` |
| TC-E3-02-06 | 3 | Feature | `test_TC_E3_02_06_owner_is_emailed_and_events_fire_after_commit` |
| TC-E3-02-07 | 4 | Feature | `test_TC_E3_02_07_rejecting_a_never_approved_ad_frees_its_slot` |
| TC-E3-02-08 | 4 | Feature | `test_TC_E3_02_08_rejecting_a_revision_keeps_the_slot_and_live_version` |
| TC-E3-02-09 | all | Feature | `test_TC_E3_02_09_queue_routes_need_ads_review` |
| TC-E2-01-30 | 2 | Feature | `test_TC_E2_01_30_pending_ad_in_hidden_category_is_approved` |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-02-BE | [123nktk11bj](https://app.clickup.com/t/123nktk11bj) | Review queue, approve, reject with reason, allowance returned on rejection |
| E3-02-FE | [123nktk11bk](https://app.clickup.com/t/123nktk11bk) | Review screen with filters |
| E3-02-UI | [123nktk11bm](https://app.clickup.com/t/123nktk11bm) | Review screen design |
| E3-02-TEST | [123nktk11bn](https://app.clickup.com/t/123nktk11bn) | Approve, reject, notification sent, audit entry written |
