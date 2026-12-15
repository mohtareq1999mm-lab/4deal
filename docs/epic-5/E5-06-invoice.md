# E5-06 Invoice

ClickUp: [E5-06 Invoice](https://app.clickup.com/t/123nktk118d) (pulled 2026-12-15). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-6. Decision status: Confirmed.

GitHub: #77 (row and number), #78 (PDF and endpoints).

User story: As an advertiser, I want an invoice after approval, so that I have a record of the payment.

## Acceptance criteria (word for word)

1. An invoice is created only on approval, never before.
2. It stores a frozen copy: package name, price, discount, total, date, number and user; later price changes do not alter it.
3. The PDF carries the signature or stamp image from settings, placed automatically.
4. The user sees it in their account and is notified.
5. A coupon shows as a discount line.
6. The number is sequential, for example INV-2026-000001.
7. Arabic text in the PDF must render correctly; test it on a real invoice early.
8. There are no tax lines in Release 1.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E5-06-BE | [123nktk11dv](https://app.clickup.com/t/123nktk11dv) | Invoice frozen copy, sequential number, PDF with signature image |
| E5-06-FE | [123nktk11dx](https://app.clickup.com/t/123nktk11dx) | Invoice list and download |
| E5-06-UI | [123nktk11dy](https://app.clickup.com/t/123nktk11dy) | Invoice template in Arabic and English (fix the amount column heading alignment seen in the sample) |
| E5-06-TEST | [123nktk11dz](https://app.clickup.com/t/123nktk11dz) | Price change after issue does not alter the invoice; Arabic PDF renders correctly; discount line shows |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E5-06-01 ...), attach evidence, record result.

## Criteria as decided 2026-12-15

Decisions: D1, D10, D11, D18, D21, D23, D24, D27 in [PLAN.md](PLAN.md).

- An invoice row is written only inside the approval transaction (E5-04). It is an internal document, not a tax invoice; no tax lines.
- Frozen copy: number, Cairo date, user name, email and mobile, package name, ad count and period, method, `price`, `discount` (0 until Epic 6), `total` in EGP, locale, signature file path. Later package, price, user or signature changes do not alter it. Old signature files are never deleted.
- Number `INV-{YYYY}-{000001}`: Cairo year of approval, a counter row per year locked inside the approval transaction; no gaps, no reuse.
- PDF made once by the queued job (E5-04) with `mpdf/mpdf`, in the user's locale at approval (Arabic by default): Arabic shaped, right to left; signature bottom right in Arabic, bottom left in English. Title "فاتورة" / "Invoice". Not regenerated on a later language change. The discount line shows even when 0.
- `GET /me/invoices` (newest first, paged) and `GET /me/invoices/{id}/pdf` (stored file). Not rendered yet: 409 `payments.invoice_not_ready`. Another user's invoice: 404.
- mPDF is GPL-2.0-only: fine only while the backend runs on our own servers (D21).

## Test cases

Criterion numbers refer to the bullets of "Criteria as decided", in order. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E5-06-01 | 1 | Integration | `test_TC_E5_06_01_invoice_exists_only_after_approval` |
| TC-E5-06-02 | 2 | Feature | `test_TC_E5_06_02_price_change_after_issue_does_not_alter_the_invoice` |
| TC-E5-06-03 | 2 | Integration | `test_TC_E5_06_03_new_signature_upload_does_not_change_an_issued_invoice` |
| TC-E5-06-04 | 3 | Integration | `test_TC_E5_06_04_numbers_are_sequential_per_cairo_year_without_gaps` |
| TC-E5-06-05 | 3 | Integration | `test_TC_E5_06_05_rolled_back_approval_does_not_use_a_number` |
| TC-E5-06-06 | 4 | Integration | `test_TC_E5_06_06_pdf_is_rendered_once_in_the_user_locale_with_discount_line` |
| TC-E5-06-07 | 4 | Manual | Arabic PDF: shaping, right-to-left layout, signature position (sample accepted 2026-12-15; repeat on the real template) |
| TC-E5-06-08 | 5 | Feature | `test_TC_E5_06_08_owner_lists_and_downloads_own_invoices` |
| TC-E5-06-09 | 5 | Feature | `test_TC_E5_06_09_pdf_not_ready_gets_409` |
| TC-E5-06-10 | 5 | Feature | `test_TC_E5_06_10_another_users_invoice_gets_404` |
