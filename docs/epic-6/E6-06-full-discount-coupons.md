# E6-06 Full-discount coupons

ClickUp: [E6-06 Full-discount coupons](https://app.clickup.com/t/123nktk118k) (pulled 2026-12-17). Priority: P1. Teams: BE, FE. Sprint: sprint-7. Decision status: Confirmed.

GitHub: not created yet.

User story: As an advertiser with a 100 percent coupon, I want to get a package without paying, so that the partner deal works.

## Acceptance criteria (word for word)

1. No payment proof is required when the amount to pay is zero.
2. The Admin still approves the request.
3. The invoice shows the full discount and a total of zero.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E6-06-BE | [123nktk11eh](https://app.clickup.com/t/123nktk11eh) | Zero-amount request flow and invoice |
| E6-06-FE | [123nktk11ej](https://app.clickup.com/t/123nktk11ej) | Purchase flow without proof when the amount is zero |
| E6-06-TEST | [123nktk11ek](https://app.clickup.com/t/123nktk11ek) | Approval creates the subscription and a zero invoice |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E6-06-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-17

Decisions: D3, D13 in [PLAN.md](PLAN.md). Needs the Epic 5 changes listed in PLAN.md "Depends on Epic 5" (four columns nullable, one migration), not made until the user confirms.

- A request whose total is 0 after the discount needs no proof and no method; sending a proof or a method gets 422. A request with a total above 0 without a method or a proof still gets 422.
- The request is `pending`; the Admin approves it. Approval confirms the coupon use, creates the subscription and issues the invoice with its number, a discount equal to the price and a total of 0.
- The invoice PDF, in Arabic and English, hides the method row when there is no method.
- The owner's and the Admin's request views and the invoice view return `method: null`.
- The "payment confirmed" in-app notification and mail show a total of 0.
- Rejection and owner cancel release the use as for any other request.

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E6-06-01 | 1 | Feature | `test_TC_E6_06_01_zero_total_request_needs_no_proof_and_no_method` |
| TC-E6-06-02 | 1 | Feature | `test_TC_E6_06_02_proof_sent_with_a_zero_total_gets_422` |
| TC-E6-06-03 | 1 | Feature | `test_TC_E6_06_03_method_sent_with_a_zero_total_gets_422` |
| TC-E6-06-04 | 1 | Feature | `test_TC_E6_06_04_non_zero_request_without_method_or_proof_gets_422` |
| TC-E6-06-05 | 2 | Feature | `test_TC_E6_06_05_approval_gives_subscription_and_numbered_invoice_with_total_0` |
| TC-E6-06-06 | 3 | Integration | `test_TC_E6_06_06_pdf_in_arabic_and_english_has_no_method_row` |
| TC-E6-06-07 | 4 | Feature | `test_TC_E6_06_07_request_and_invoice_views_return_method_null` |
| TC-E6-06-08 | 5 | Feature | `test_TC_E6_06_08_payment_confirmed_notification_and_mail_show_total_0` |
| TC-E6-06-09 | 6 | Feature | `test_TC_E6_06_09_rejecting_or_cancelling_a_zero_total_request_releases_the_use` |
