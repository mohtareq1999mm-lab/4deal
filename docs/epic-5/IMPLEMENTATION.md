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

Architecture fixes found before the build (review of the code Epic 5 touches):

- Reminders retry a failed queued send. `sendOnce` now claims a (subject, milestone) with a lease and marks it delivered only when the notification is sent; a lost send is retried after the lease. This is what D10 needs for the payment-confirmed job. New columns `claimed_at` and `notification_id` on `notification_reminders`.
- The audit masker keeps only the last four characters of `account_number` and `iban`, and never stores a `proof` key (D16 audits).
- Two Epic 4 tests (`StoppedAdsTest`, `SubscriptionTickTest`) mark the claim delivered by hand because `Notification::fake()` never sends. The user approved this on 2026-12-16.

## Epic 4 and Epic 11 code changed (all approved by the user)

- D30: `grant` takes `?array $terms`.
- Parent class of five Subscriptions notifications and the Ads notifications changed to `AccountNotification` (behaviour identical).
- The two test files above.

## Still to build

#74 payment requests with proof and owner cancel (also TC-E5-01-08, TC-E5-04-10, the shared private-disk file helper), #76 Admin review and rejection (also the Payments officer role on existing databases), #78 invoice PDF, payment confirmed notification and invoice endpoints, #79 epic close.

## Open

- The old `{name, details, enabled}` payment method data is not migrated (no real data yet). Check before deploy.
- `SetLocale` does not default to Arabic when a request has no `Accept-Language`. Existing behaviour.
