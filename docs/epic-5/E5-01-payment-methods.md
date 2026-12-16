# E5-01 Payment methods

ClickUp: [E5-01 Payment methods](https://app.clickup.com/t/123nktk1188) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #73 (TC-E5-01-08 in #74).

User story: As an Admin, I want to manage payment methods, so that users know where to pay.

## Acceptance criteria (word for word)

1. The Admin adds methods with a name (Arabic required, English optional), instructions and an account number, and can change the number later.
2. The Admin can enable or disable each method from settings; a disabled method is not offered.
3. A method has a type, manual for now, so an online method can be added later without changing the purchase request.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-01-BE | [123nktk11da](https://app.clickup.com/t/123nktk11da) | Payment methods API with type and enabled flag |
| E5-01-FE | [123nktk11db](https://app.clickup.com/t/123nktk11db) | Admin screen; method list in the purchase flow |
| E5-01-UI | [123nktk11dc](https://app.clickup.com/t/123nktk11dc) | Method cards and instructions |
| E5-01-TEST | [123nktk11dd](https://app.clickup.com/t/123nktk11dd) | Disabled method is not offered; changed account number shows at once |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-01-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D2, D3 in [PLAN.md](PLAN.md).

- Methods stay in the `payment_methods` setting. Each entry is `{id, type, name{ar,en}, instructions{ar,en}, account_number, enabled}`; `id` is a UUID made by the server and kept across edits; `type` takes only `manual`. Changes need `settings.update_payment_methods`, are audited, and alert every Super Admin (as in Epic 1).
- `GET /api/v1/payment-methods`: signed-in users only, enabled methods only, name and instructions in the reader's language, with the account number. A change shows at once.
- A payment request naming a disabled or unknown method gets 422.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-01-01 | 1 | Feature | `test_TC_E5_01_01_admin_saves_methods_in_the_new_shape_with_stable_ids` |
| TC-E5-01-02 | 1 | Feature | `test_TC_E5_01_02_method_change_is_audited_and_alerts_super_admins` |
| TC-E5-01-03 | 1 | Feature | `test_TC_E5_01_03_type_other_than_manual_is_refused` |
| TC-E5-01-04 | 2 | Feature | `test_TC_E5_01_04_disabled_method_is_not_offered` |
| TC-E5-01-05 | 2 | Feature | `test_TC_E5_01_05_changed_account_number_shows_at_once` |
| TC-E5-01-06 | 2 | Feature | `test_TC_E5_01_06_method_list_uses_the_reader_language` |
| TC-E5-01-07 | 2 | Feature | `test_TC_E5_01_07_visitor_gets_401_on_method_list` |
| TC-E5-01-08 | 3 | Feature | `test_TC_E5_01_08_request_with_disabled_method_gets_422` |
