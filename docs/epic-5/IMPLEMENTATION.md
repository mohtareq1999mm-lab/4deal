# Epic 5 implementation record

What was built, where, and what is still open. The decisions are in [PLAN.md](PLAN.md); this file records the code. It grows with each merged ticket and is finished at the epic close (#79).

Integration branch: `epic-5` (from `epic-4` at `1fa521e`). Spec #71.

## Built

| Ticket | Result | Code | Tests |
|---|---|---|---|
| #72 | `grant` takes frozen package terms (D30). With terms it does not lock or reload the package. The copied field list exists once, as `Subscription::COPIED_FIELDS`; the repository builds the terms (`copiedTerms`) from a package or from frozen terms, so the service names no model. | `modules/Subscriptions` (Subscription, SubscriptionService, SubscriptionRepository) | TC-E5-04-09 and two guards in `SubscriptionGrantTest`. TC-E5-04-10 moves to #74. |
| #73 | Payment methods (D2, D3). New `modules/Payments` with the typed `PaymentMethod` value object, `GET /api/v1/payment-methods` (enabled only, reader's language). The data stays in the `payment_methods` setting; the Settings shape check, seeder and controller doc use the new shape. | `modules/Payments`, `modules/Settings` | TC-E5-01-01 to 07. TC-E5-01-08 moves to #74. |
| #75 | Admin in-app notifications API (D19, D20). Admin is Notifiable. Four routes under `admin/notifications` (list, unread count, read all, read one), scoped to the signed-in Admin. The shared notification base moved from Ads to `modules/Notification` as `AccountNotification` and takes a User or an Admin. | `modules/Notification`, `modules/Admin`, Ads and Subscriptions notification classes (parent class only) | TC-E5-03-09, TC-E5-03-10 |
| #76 | Admin review and rejection (D12 to D16, D19, D25). Permissions, Payments officer role grant (seeder, also on a re-seed), Admin list, detail, proof stream and reject routes, in-app notification to Admins with `payments.view`, rejection notification to the user. Approve is #77. | `modules/Payments`, `modules/Admin` (repository), `modules/Authorization` | TC-E5-03-01 to 08 (approve half of 07 moves to #77), TC-E5-05-01 to 04, TC-E5-05-09 reject side, TC-E5-02-13 |
| #77 | Approval and the invoice row (D5, D7, D10 transaction part, D11, D16, D18, D23). `POST admin/payment-requests/{id}/approve` (`payments.approve`): one transaction locks the request, then the user, calls `grant` with the frozen snapshot, issues the invoice, marks the request approved with reviewer and time, writes audit `payment.approved`. Tables `invoices` (frozen copy, only `pdf_path` is filled later) and `invoice_counters` (one locked row per Cairo year, number `INV-{YYYY}-{000001}`, a rollback releases the number). No job and no notification yet. | `modules/Payments` (PaymentApprovalService, InvoiceService, InvoiceRepository, Invoice, InvoiceCounter) | TC-E5-03-07 (both halves), TC-E5-04-01 to 05, TC-E5-06-01 to 05. TC-E5-04-06 to 08 and TC-E5-06-06 to 10 move to #78. |
| #78 | Invoice PDF, payment confirmed notification and invoice endpoints (D10, D13, D15, D18, D21, D23, D24). After the approval transaction commits, `PaymentApprovalService` dispatches `ProcessInvoiceDocument` (5 tries, backoff 1, 5, 15 and 60 minutes). `InvoiceDocumentService::deliver` locks the invoice row, renders the PDF with mPDF only when `pdf_path` is empty (`InvoicePdfRenderer`, view `payments::invoice-pdf`, texts in `lang/{ar,en}/invoice.php`, shows only the frozen invoice row and its stored signature path, mPDF temp dir `storage/framework/cache/mpdf`), stores it on the private disk through `PrivateFileStore::putContents`, then sends `PaymentConfirmedNotification` once with `ReminderService::sendOnce` (milestone `payment_confirmed`): in the app (text built at read time) and by email on `emails.layout` with the PDF attached, in the user's locale. A PDF failure never touches the approval. User routes `GET me/invoices`, `GET me/invoices/{id}`, `GET me/invoices/{id}/pdf` (streamed, never a URL; 409 `payments.invoice_not_ready` while `pdf_path` is empty; another user's invoice 404). | `modules/Payments` (Jobs, InvoiceDocumentService, InvoiceService, InvoicePdfRenderer, PaymentConfirmedNotification and Mail, InvoiceController and Resource), `app/Support/Files/PrivateFileStore` | TC-E5-04-06 to 08, TC-E5-06-06, TC-E5-06-08 to 10. TC-E5-06-07 is a manual check, open for the user. |

Architecture fixes found before the build (review of the code Epic 5 touches):

- Reminders retry a failed queued send. `sendOnce` now claims a (subject, milestone) with a lease and marks it delivered only when the notification is sent; a lost send is retried after the lease. This is what D10 needs for the payment-confirmed job. New columns `claimed_at` and `notification_id` on `notification_reminders`.
- The audit masker keeps only the last four characters of `account_number` and `iban`, and never stores a `proof` key (D16 audits).
- Two Epic 4 tests (`StoppedAdsTest`, `SubscriptionTickTest`) mark the claim delivered by hand because `Notification::fake()` never sends. The user approved this on 2026-12-16.

## Epic 4 and Epic 11 code changed (all approved by the user)

- D30: `grant` takes `?array $terms`.
- Parent class of five Subscriptions notifications and the Ads notifications changed to `AccountNotification` (behaviour identical).
- The two test files above.
- One line in Epic 4 `SubscriptionsEndpointTest` (T-C-E4-07-06 now counts `PaymentRequest` rows, because the table exists). One line in Epic 11 `EmailLayoutTest` for the two new mails.

## Still to build

Nothing. #72 to #78 are built and closed. Code review (2026-12-16) found no hard standards violation. The three spec deviations were fixed in `e5-fix`: `reviewed_at` from `BusinessTime`, a clean `not_found` when the package row is gone at approval, and the PLAN Locks text now matches the code. Refactor smells (duplicated guard, untyped snapshots, `PaymentReviewService` size) were left as judgement calls.

## Licence rule (D21, D26)

mPDF (`mpdf/mpdf` 8.3.x, the one new dependency of Epic 5) is GPL-2.0-only. It is fine only while the backend runs on our own servers. If the source is ever handed to another party, the PDF library must be replaced (for example by `tecnickcom/tcpdf`, LGPL-3.0-or-later). It is used directly in `InvoicePdfRenderer`, which is the only place that names it.

## Open

- The old `{name, details, enabled}` payment method data is not migrated (no real data yet). Check before deploy.
- `SetLocale` does not default to Arabic when a request has no `Accept-Language`. Existing behaviour.
- TC-E5-06-07 (manual): look at a real Arabic invoice PDF from the real template: shaping, right to left, signature bottom right (Arabic) and bottom left (English), the Amount heading aligned over the amounts, the plus sign at the start of the mobile number. Not checked by eye by the implementer (no PDF viewer in the build environment); two render samples are in the session scratchpad `invoice-out/new-ar.pdf` and `new-en.pdf`.
