# Epic 5 (Payments and invoices): Plan

Status: **confirmed 2026-12-15**. No code until the user says to start the build. GitHub spec #71, tickets #72 to #79 (spec blocked by Epic 4 spec #60; #72 blocked by #63; both closed). Integration branch: `epic-5`, from `epic-4` at `1fa521e` (Epic 4 and Epic 11 merged to `dev` and `main`).

Story specs: `docs/epic-5/E5-NN-*.md`. Task list and links: `docs/epic-5/tasks.md`. Build runbook: `IMPLEMENTATION.md` (written when the build starts).

Source: [Epic 5: Payments and invoices](https://app.clickup.com/t/123nktk1170) in ClickUp (6 stories, 21 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-5/` on 2026-12-15. Decisions D1 to D30 were settled with the user in a grilling session on 2026-12-15 (questions Q1 to Q30; decision Dn answers question Qn). Several stories no longer match ClickUp word for word; each spec lists the criteria as decided. ClickUp is rewritten only after the user's go-ahead.

**Depends on Epic 4** (`docs/epic-4/`, `SubscriptionService::grant`) and on **Epic 11** (Notifications foundation, already in `epic-4`). Epic 5 is planned on top of Epic 4 as it is built.

## What we build

Payment is manual: the user pays outside the platform and uploads proof; the Admin's approval creates the subscription and the invoice in one step.

- Payment methods the Admin manages, and the list users pick from (E5-01).
- The user's payment request with one proof file, cancel while pending (E5-02, E5-05).
- The Admin review: list, detail, proof, approve, reject; Admin in-app notifications (E5-03).
- Approval in one transaction: subscription from the frozen package terms, invoice, audit; then the PDF and the notification (E5-04).
- Rejection with a reason; a new request at once (E5-05).
- The invoice: frozen copy, sequential number, PDF with the signature image (E5-06).

Not in this epic: coupons (Epic 6: the code field, its checks, confirm and release, the discount line, full-discount requests without proof); online payment; tax lines; an Admin endpoint to download invoices.

## Decisions and why

| Decision | Choice | Why | Rejected |
|---|---|---|---|
| Coupons (D1) | Epic 5 ships without coupons. Requests and invoices still store `price`, `discount` (always 0) and `total`. Epic 6 adds coupon use (E6-03, E6-06). ClickUp E5 criteria are rewritten after the user's go-ahead. | Coupons are Epic 6 (P1, wave 4), built after Epic 5. | Coupon use before coupon batches exist. |
| Payment methods (D2) | Stay in the existing `payment_methods` setting, widened to `{id, type, name{ar,en}, instructions{ar,en}, account_number, enabled}`. `id` is a UUID made by the server, kept across edits. `type` takes only `manual`. The existing permission `settings.update_payment_methods`, audit and Super Admin alert are reused. Epic 1 code touched: the shape check in `SettingsService`, the `SettingsController` doc, the four seeded methods in `SettingsSeeder`, and the Epic 1 `payment_methods` tests (updated to the new shape, none removed). A request stores a copy of the method when submitted. | Reuses what Epic 1 built. | A new table. |
| Method list (D3) | `GET /api/v1/payment-methods`, signed-in users only, enabled methods only, in the reader's language. A request naming a disabled or unknown method gets 422. | Only the purchase flow needs it. | Public. |
| Proof file (D4) | One file per request, multipart on `POST /me/payment-requests`, stored on the `private` disk. JPG, PNG, WEBP or PDF, up to 5 MB, magic bytes checked. Missing or invalid: 422. No presigned upload. | Proofs are small. | Presigned upload like ad media. |
| Request states (D5) | `pending`, `approved`, `rejected`, `cancelled`. The last three are final. The owner can cancel their own pending request; this frees the one-pending-per-package rule. Approve, reject and cancel lock the request row and check it is still `pending`; the loser of a race gets 409 `payments.request_not_pending`. The Admin cannot reopen a rejected request; the user sends a new one. A pending request never changes by itself. | User answer Q5. | No cancel; auto-reject. |
| Frozen request (D6) | At submission the request copies the package name and price and the method (id, name, account number). A package not on sale gets 409 `packages.not_on_sale`. A pending request can still be approved after the package stops selling or its method is disabled. | The user pays the price they saw. | Reading the live package at approval. |
| Frozen terms (D7) | The request also freezes the package terms: `package_snapshot` holds `name` plus every field in `Subscription::COPIED_FIELDS` (price, ad count, period, rights, media limits). Approval passes them to `grant`, so the user gets what they paid for. | User answer Q7. | Terms read from the package at approval. |
| One pending per package (D8) | Checked under a lock on the user row: a second pending request for the same package gets 409 `payments.request_pending`. Requests for different packages are allowed. Buying a package the user already holds is allowed (Epic 4 D4). Creation is throttled to 10 requests an hour per user. | ClickUp E5-02. | A database unique index (states make it awkward). |
| PDF library (D9) | Superseded by D21. | | |
| Approval (D10) | One transaction: lock the request, then the user; `grant(user, package, purchase, terms: snapshot)`; write the invoice row (number, frozen package name, ad count, period, price, discount, total, date, user name, email and mobile, method, locale, signature file path); audit. After commit, one queued job renders the PDF once onto the `private` disk (skipped when the file exists), then sends "payment confirmed" through Epic 11 `ReminderService::sendOnce($invoice, 'payment_confirmed', ...)`. The job retries: 5 tries, backoff 1, 5, 15 and 60 minutes; a final failure reaches the existing failed-job alert. A PDF failure never rolls back an approval. Downloads serve the stored file. | All or nothing for the money part; a slow or broken PDF cannot undo a paid approval; no duplicate notification on retry. | PDF inside the transaction. |
| Invoice number (D11) | `INV-{YYYY}-{000001}`: the Cairo year of approval, a counter row per year locked inside the approval transaction. No gaps, no reuse. | A rollback releases the number. | A global auto-increment (gaps). |
| Permissions (D12) | `payments.view` (list, detail, proof), `payments.approve`, `payments.reject`. The seeded "Payments officer" role (`مسؤول مدفوعات`) gets all three; Super Admin gets them through `permissions:sync`. | One permission per action (E1-04). | |
| Proof access (D13) | Streamed through an Admin endpoint after the `payments.view` check; the owner can download their own proof. No public or temporary URL. | The proof holds personal payment data. | Temporary URLs. |
| Rejection (D14) | A reason is required, up to 500 characters; the user sees it. The user may submit a new request at once. | ClickUp E5-03, E5-05. | |
| User notifications (D15) | Two Epic 11 notifications, in the app and by email, in the user's language, after commit: "payment confirmed" (package, amount, invoice number, PDF attached to the email) and "payment rejected" (package and reason). | Epic 11 README: payment notifications ship with Epic 5. | |
| Audit (D16) | `payment.approved` (invoice number, subscription id), `payment.rejected` (reason), `payment.cancelled` (the user is the actor). Viewing a proof is not audited. | | Auditing every proof view. |
| Module and order (D17) | New module `modules/Payments`: requests, invoices, Admin review. Methods stay in Settings. Built after Epic 4; the GitHub spec is blocked by spec #60. | | |
| Naming (D18) | "Invoice" everywhere: number `INV-...`, table `invoices`, API `/me/invoices`, PDF title "Invoice" / "فاتورة", setting key `invoice_signature`. ClickUp E5-06 stays "Invoice". It is an internal document, not a tax invoice. | User answer Q18. | "Receipt". |
| Admin notification (D19) | Every active Admin holding `payments.view` gets "new payment request" (package, amount, user) in the app only, no email. | User answer Q15, Q19. | |
| Admin notification API (D20) | `Admin` becomes `Notifiable`. `GET admin/notifications`, `GET admin/notifications/unread-count`, `POST admin/notifications/{id}/read`, `POST admin/notifications/read-all` on the Admin guard in `modules/Notification`, reusing the Epic 11 service and resource. The Admin review list response carries `meta.pending_count`. | The Epic 11 API serves Users only. | |
| PDF library and licence (D21) | `mpdf/mpdf`, used directly with no wrapper. It shapes Arabic and lays out right to left; a throwaway sample (Arabic and English) was accepted by the user on 2026-12-15. **Licence: GPL-2.0-only. It is fine only while the backend runs on our own servers. If the source is ever handed to another party, the PDF library must be replaced** (for example by `tecnickcom/tcpdf`, LGPL-3.0-or-later). mPDF enters the repo in the first Epic 5 build ticket. | User answers Q9, Q21. | dompdf (weak Arabic); spatie/laravel-pdf (needs Chrome). |
| Payment records (D22) | The proof file and the request row are kept for every final state and never deleted. | They are payment records. | |
| PDF content (D23) | Made once, in the user's locale at approval (Arabic by default). Number and date (Cairo), user name, email and mobile, package name, ad count and period, method, price, discount (0) and total in EGP, the signature image (bottom right in Arabic, bottom left in English). No tax lines. Not regenerated on a later language change. The signature path is stored on the invoice; each `invoice_signature` upload gets a new path, and old signature files are never deleted. | User answer Q23. | Bilingual PDF; regenerating on demand. |
| User endpoints (D24) | `GET /payment-methods`, `POST /me/payment-requests`, `GET /me/payment-requests` (newest first, paged), `GET /me/payment-requests/{id}`, `GET /me/payment-requests/{id}/proof`, `POST /me/payment-requests/{id}/cancel`, `GET /me/invoices`, `GET /me/invoices/{id}/pdf`. A PDF not rendered yet: 409 `payments.invoice_not_ready`. Another user's request or invoice: 404. | | |
| Admin endpoints (D25) | `GET admin/payment-requests` (filters `status` default `pending`, `package_id`, `method_id`, `user_id`, `from` and `to` by Cairo submitted date; oldest first for pending, newest first otherwise; paged; `meta.pending_count`), `GET admin/payment-requests/{id}` (with the snapshot and a "package changed since request" flag), `GET .../{id}/proof`, `POST .../{id}/approve`, `POST .../{id}/reject`. | | |
| Where the licence rule lives (D26) | In D21 and one PROJECT_LOG line. No new ADR file; ADRs 0001 to 0012 stay. | Standing rule: decisions go in the epic PLAN. | ADR 0013. |
| Invoice sample (D27) | A throwaway mPDF sample was built outside the repo before the docs and accepted by the user on 2026-12-15 (shaping, right-to-left layout, signature placement). Table header alignment is left to the E5-06 design sub-task. | Prove Arabic before committing to the library. | |
| Epic 4 changes (D28) | Epic 5 is planned on top of Epic 4 as it is built. Any mismatch with Epic 4 found while planning or building: stop and ask the user with the options and their cost before changing anything. D30 is the one approved Epic 4 change. | User answer Q28. | |
| Glossary (D29) | New terms: Payment method, Payment request, Proof of payment, Invoice (an internal document, not a tax invoice). Subscription: "created when a payment request is approved". | | |
| `grant` takes terms (D30) | Fact (2026-12-15, #63 in progress): `grant` reloads the package with a lock and copies its current values, so frozen terms cannot be passed in. Change: `grant` gets an optional last parameter `?array $terms = null` and copies `$terms ?? the package's current values`; the list of copied fields moves into one constant `Subscription::COPIED_FIELDS`, which Epic 5 also uses for the snapshot. The gift is unchanged. Tests: Epic 4 "grant uses given terms", and a guard that the snapshot keys equal the copied columns. Done in Epic 5's first ticket, after #63 is merged. Cost about 1 hour. | One owner for copying. | Overwriting the subscription after `grant` (two owners); a `PackageTerms` class (2 to 3 hours, one caller). |

## Locks

Approve, reject and cancel lock the request row first, then the user row. Submission locks the user row, then the package row (so a package stopped at the same time cannot be sold, D6). Approval does not lock the package: `grant` takes the frozen terms and does not reload it (D30). No cycle.

The rejection and confirmation notifications are queued after commit (`AccountNotification` is `ShouldQueueAfterCommit`), so D15's "after commit" holds.

## Error codes (new)

`payments.request_pending` (409), `payments.request_not_pending` (409), `payments.invoice_not_ready` (409), `packages.not_on_sale` (409). Validation failures (proof, method, reason) use the standard 422.

## Effort

Backend about 5 to 6 days (methods 0.5, request 1, review and Admin notifications 1.5, approval 1, cancel and reject 0.5, invoice and PDF 1.5). Front end about 3 days. UI about 2 days. Starts after Epic 4.
