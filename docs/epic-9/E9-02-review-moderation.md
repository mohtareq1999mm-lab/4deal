# E9-02 Review moderation

ClickUp: [E9-02 Review moderation](https://app.clickup.com/t/123nktk1194) (pulled 2026-12-20). Priority: P1. Teams: BE, FE. Sprint: sprint-10. Decision status: Confirmed.

User story: As an Admin, I want to approve reviews before they show, so that abuse does not appear.

## Acceptance criteria (word for word)

1. A new review is pending until the Admin approves or rejects it.
2. An edited review goes back to pending.
3. Only approved reviews show and count.
4. Every decision is audited.
5. Every review, including its text, needs Admin approval before it shows; there is no number setting.
6. The Admin can approve in bulk and reject in bulk, by a list of IDs.
7. A bulk rejection uses one reason for the batch and writes one audit entry per review.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E9-02-BE | [123nktk11gb](https://app.clickup.com/t/123nktk11gb) | Review states, moderation actions, bulk approve and bulk reject by a list of IDs |
| E9-02-FE | [123nktk11gc](https://app.clickup.com/t/123nktk11gc) | Review queue screen |
| E9-02-UI | [123nktk11gd](https://app.clickup.com/t/123nktk11gd) | Queue design |
| E9-02-TEST | [123nktk11ge](https://app.clickup.com/t/123nktk11ge) | Pending reviews do not count; an edit removes it from the counts until approved; bulk ... |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E9-02-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-20

Decisions: D5, D6, D7, D8, D15, D20, D22 in [PLAN.md](PLAN.md).

1. A review is `pending`, `approved` or `rejected`. A new review is pending.
2. An edit of an approved review sends it back to pending and out of the counts until approved again; an edit of a rejected review resubmits it; an edit of a pending review updates it in place (no new queue item).
3. Only approved reviews show (public list, rating box) and count (E9-03).
4. Every approval and rejection writes an audit entry with the status change, the reason and the review id, never the comment text.
5. Every review needs approval, text or not; there is no setting.
6. Bulk approve and bulk reject take at most 100 ids. Ids that are not pending are skipped; the response lists `done` and `skipped`.
7. A rejection, single or bulk, needs a reason of 10 to 500 characters that tells the reviewer what to change; a bulk rejection uses one reason and writes one audit entry per review.
8. A rejection notifies the reviewer (database and mail) with the reason. Approval sends nothing.
9. The Admin cannot edit review text.
10. Queue: oldest first by default, paginated, filters status, ad and date; item fields as in D15. Pending reviews on paused, expired or suspended ads can still be moderated.
11. All moderation routes need `reviews.moderate`.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/admin/reviews` | `admin`, `reviews.moderate` | Review queue, paginated |
| `POST /api/v1/admin/reviews/{review}/approve` | `admin`, `reviews.moderate` | The review, `approved` |
| `POST /api/v1/admin/reviews/{review}/reject` | `admin`, `reviews.moderate` | The review, `rejected` |
| `POST /api/v1/admin/reviews/bulk-approve` | `admin`, `reviews.moderate` | `{done, skipped}` |
| `POST /api/v1/admin/reviews/bulk-reject` | `admin`, `reviews.moderate` | `{done, skipped}` |

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E9-02-01 | 1, 3 | Feature | `test_TC_E9_02_01_pending_reviews_do_not_show_or_count` |
| TC-E9-02-02 | 2 | Feature | `test_TC_E9_02_02_an_edit_removes_it_from_the_counts_until_approved` |
| TC-E9-02-03 | 2 | Feature | `test_TC_E9_02_03_editing_a_rejected_review_resubmits_it` |
| TC-E9-02-04 | 2 | Feature | `test_TC_E9_02_04_editing_a_pending_review_updates_it_in_place` |
| TC-E9-02-05 | 4 | Feature | `test_TC_E9_02_05_approve_and_reject_are_audited_without_the_comment_text` |
| TC-E9-02-06 | 6 | Feature | `test_TC_E9_02_06_bulk_approve_skips_reviews_that_are_not_pending` |
| TC-E9-02-07 | 6, 7 | Feature | `test_TC_E9_02_07_bulk_reject_uses_one_reason_and_writes_one_audit_entry_per_review` |
| TC-E9-02-08 | 6 | Feature | `test_TC_E9_02_08_bulk_actions_refuse_more_than_100_ids` |
| TC-E9-02-09 | 7 | Feature | `test_TC_E9_02_09_rejection_reason_must_be_10_to_500_characters` |
| TC-E9-02-10 | 8 | Feature | `test_TC_E9_02_10_rejection_notifies_the_reviewer_with_the_reason` |
| TC-E9-02-11 | 10 | Feature | `test_TC_E9_02_11_queue_is_oldest_first_and_filters_by_status_ad_and_date` |
| TC-E9-02-12 | 11 | Feature | `test_TC_E9_02_12_moderation_needs_reviews_moderate` |
