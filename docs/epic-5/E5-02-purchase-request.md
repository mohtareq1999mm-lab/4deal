# E5-02 Purchase request

ClickUp: [E5-02 Purchase request](https://app.clickup.com/t/123nktk1189) (pulled 2026-12-15). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #74 (TC-E5-02-13 in #76).

User story: As an advertiser, I want to request a package and send my payment proof, so that my subscription can be approved.

## Acceptance criteria (word for word)

1. The user picks a package and a payment method, sees the instructions and the amount, pays outside the platform, uploads proof, and may enter a coupon.
2. The request is submitted only when everything required is uploaded.
3. A user can have requests for different packages at the same time, but only one pending request per package.
4. A pending request stays pending until the Admin acts; it never rejects itself.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-02-BE | [123nktk11de](https://app.clickup.com/t/123nktk11de) | Purchase request API, proof upload, one pending request per package |
| E5-02-FE | [123nktk11df](https://app.clickup.com/t/123nktk11df) | Request flow: package, method, proof, coupon (coupon moves to Epic 6) |
| E5-02-UI | [123nktk11dg](https://app.clickup.com/t/123nktk11dg) | Request screens and status page |
| E5-02-TEST | [123nktk11dh](https://app.clickup.com/t/123nktk11dh) | Missing proof blocks submit; second pending request for the same package is refused |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-02-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D1, D4, D5, D6, D7, D8, D19, D22, D24 in [PLAN.md](PLAN.md).

- `POST /me/payment-requests` (multipart) with `package_id`, `method_id` and one proof file: JPG, PNG, WEBP or PDF, up to 5 MB, magic bytes checked, stored on the `private` disk. Missing or invalid: 422. No coupon field (Epic 6).
- The request freezes the package snapshot (`name` plus `Subscription::COPIED_FIELDS`, price included), a copy of the method (id, name, account number), `price`, `discount` (0) and `total`. A package not on sale: 409 `packages.not_on_sale`.
- One pending request per package, checked under a lock on the user row: 409 `payments.request_pending`. Different packages are allowed; a package the user already holds is allowed. Throttle: 10 requests an hour per user.
- States `pending`, `approved`, `rejected`, `cancelled`. A pending request changes only by an Admin action or the owner's cancel (E5-05); it never changes by itself.
- Owner endpoints: `GET /me/payment-requests` (newest first, paged), `GET /me/payment-requests/{id}`, `GET /me/payment-requests/{id}/proof`. Another user's request: 404. Proof file and request row are never deleted.
- Every active Admin holding `payments.view` gets an in-app notification "new payment request" (package, amount, user); no email.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-02-01 | 1 | Feature | `test_TC_E5_02_01_user_submits_a_request_with_one_proof_file` |
| TC-E5-02-02 | 1 | Feature | `test_TC_E5_02_02_missing_proof_gets_422` |
| TC-E5-02-03 | 1 | Feature | `test_TC_E5_02_03_wrong_type_size_or_magic_bytes_gets_422` |
| TC-E5-02-04 | 1 | Integration | `test_TC_E5_02_04_proof_is_stored_on_the_private_disk` |
| TC-E5-02-05 | 2 | Feature | `test_TC_E5_02_05_request_freezes_package_snapshot_and_method_copy` |
| TC-E5-02-06 | 2 | Feature | `test_TC_E5_02_06_package_not_on_sale_gets_409` |
| TC-E5-02-07 | 3 | Feature | `test_TC_E5_02_07_second_pending_request_for_same_package_gets_409` |
| TC-E5-02-08 | 3 | Feature | `test_TC_E5_02_08_pending_requests_for_different_packages_are_allowed` |
| TC-E5-02-09 | 3 | Feature | `test_TC_E5_02_09_eleventh_request_in_an_hour_is_throttled` |
| TC-E5-02-10 | 4 | Integration | `test_TC_E5_02_10_pending_request_never_changes_by_itself` |
| TC-E5-02-11 | 5 | Feature | `test_TC_E5_02_11_owner_lists_and_reads_own_requests_and_proof` |
| TC-E5-02-12 | 5 | Feature | `test_TC_E5_02_12_another_users_request_or_proof_gets_404` |
| TC-E5-02-13 | 6 | Feature | `test_TC_E5_02_13_admins_with_payments_view_get_an_in_app_notification_only` |
