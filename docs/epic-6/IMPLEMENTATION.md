# Epic 6 implementation record

What was built, where, and what is still open. The decisions are in [PLAN.md](PLAN.md); this file records the code. Finished at the epic close (#96).

Integration branch: `epic-6` (from `main` at `287ff33`). Spec #89.

## Built

| Ticket | Result | Code | Tests |
|---|---|---|---|
| #90 | New module `modules/Coupons`. Partners API under `admin/partners` (list, detail, create, update, hide, unhide), unique name, hidden flag. Permissions `coupons.view` and `coupons.manage`. `permissions:sync` adds them to Super Admin and to the payments officer role through `PermissionService::DEFAULT_ROLE_PERMISSIONS` (D14). | `modules/Coupons`, `modules/Authorization` | TC-E6-01-01 to 07 |
| #92 | `method_id`, `method` (payment request) and `proof_path` (payment request) and `method_name` (invoice) are nullable (D13). One migration. InvoiceService, the PDF view and the resources read them null-safe. | `modules/Payments` (migration `2026_12_23_100000_make_method_and_proof_nullable`) | TC-E6-06-04, -06, -07 |
| #91 | Coupon batches and coupons. Batch create in one transaction, 1 to 10,000 codes (`CouponCodeGenerator`: 3 capital letters plus 6 to 12 digits, unique on the platform), disable a batch or a coupon, change name and end date only, CSV download of a batch (audited as `coupon_batch.exported`), Cairo end date to 23:59:59. Real counts per batch and per partner. | `modules/Coupons` (CouponBatchService, CouponBatchController, EloquentCouponRepository, CouponCodeGenerator) | TC-E6-01-04 to 08, TC-E6-02-01 to 09 |
| #93 | Coupon on the purchase. `CouponService` is the one seam Payments calls: `check`, `reserve`, `confirm`, `release`. `POST /me/coupons/check` previews a coupon; it shares one wrong-attempt counter with the submit (5 wrong codes per user in 15 minutes, then 429). The request freezes the code, the discount type, the discount value, the discount and the total. Reserve at submit, confirm at approval, release at reject and owner cancel. The invoice and the PDF show the code and the discount, never the partner. The last use is taken under a row lock. | `modules/Coupons`, `modules/Payments` (submit, approval, review, invoice services, resources, PDF view, migration `2026_12_24_100000_add_coupon_columns_to_payment_requests_and_invoices`), `app/Support/Api/ErrorCode`, `lang/*/errors.php`, `lang/*/invoice.php` | TC-E6-03-01 to 09, TC-E6-04-01 to 07 |
| #94 | Full-discount requests (D13). With a total of 0 the request needs no proof and no method (sending either is 422); a request with a total above 0 still needs both (422). The approval, the invoice number, the PDF and the notifications work with a total of 0. The proof routes return 404 when there is no proof and the Admin resource returns `proof_url: null`. | `modules/Payments` | TC-E6-06-01 to 09 |
| #95 | Coupon dashboard. `GET admin/coupons` (paged, filters partner, batch, status, `meta.counts` for the filter) and `GET admin/coupons/{id}` (batch, partner, status, uses left, every use with the user, request, state and times). The status SQL is one map, `EloquentCouponRepository::statusConditions()`. | `modules/Coupons` | TC-E6-05-01 to 05 |
| #96 | Epic close. Two-axis code review and fixes (below). | `modules/Coupons` | TC-E6-02-08 second half |

54 test methods carry a TC-E6 id (56 ids; a few methods cover two ids).

## Epic 5 and Epic 4 code changed (all approved by the user)

- Epic 5: the D13 migration and null-safe handling (#92); the coupon columns migration and edits to submit, approval, reject, cancel, invoice, PDF and the three resources (#93); the zero-total submit and the null-proof 404 (#94); one test, `PaymentsOfficerRoleTest`, now expects the two coupon permissions.
- Epic 4: none.
- `composer.lock`: guzzle 8.7.0 to 8.8.1 and psr7 3.6.1 to 3.7.0 for audit advisory PKSA-m2sm-vwsc-j9wy (user approved). `composer.json` unchanged.

## Code review (2026-12-18)

Two parallel reviews of `287ff33...630ab8c`, standards and spec, shown apart. No hard standards violation and no missing decision. Fixed in one commit: the missing half of TC-E6-02-08 (a disabled batch or coupon takes no new use and keeps reserved ones), a Service that named a model class, duplicated counts code (one trait, one zero array), `PartnerService::show` renamed `unhide`. Checked and left unchanged: approval always has a reserved use, because the use is reserved in the same transaction as the submit and every exit from `pending` runs under the row lock.

## Known limits

- Two Admins creating the same new partner name or the same new code at the same moment get a 500 instead of a 422. The data stays correct (`shortcut:` comment in `CouponBatchService`).
- The wrong-attempt counter is per user and lives in the cache (D5). Many accounts can still probe codes; there is no per-IP or global throttle on `POST /me/coupons/check`. A decision for later if abuse shows up.
- `CouponLastUseRaceTest` simulates a rival connection; it is not two real processes.
- The coupon status rule exists twice, in `Coupon::status()` and in the SQL map; both are tested together (`CouponStatusTest`, the dashboard tests).
- The dashboard list loads each page's uses to work out the status; fine at 15 per page, heavier for a very large `per_page`.
- `CouponDetailResource` reads the Identity `User` from inside Coupons (read-only).

## Open

- FE and UI sub-tasks stay open in ClickUp (the backend is done).
- TC-E5-06-07 from Epic 5 (look at the Arabic invoice PDF by eye) is still a manual check for the user. The zero-total PDF (no method row) is covered by `FullDiscountInvoicePdfTest`.
- Dev database `4deal` was wiped by a test run on 2026-12-17 and rebuilt with `migrate:fresh --seed`; see the project log. Any hand-made dev data before that is lost.
