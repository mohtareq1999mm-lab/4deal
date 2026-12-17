# Epic 6 (Coupons): Plan

Status: **confirmed 2026-12-17**. No code until the user says to start the build. GitHub spec and tickets: not created yet (only when the user says). ClickUp: not rewritten yet (only when the user says). Branch: `epic-6`, from `main` at `287ff33` (Epic 5 merged to `dev` and `main`).

Story specs: `docs/epic-6/E6-NN-*.md`. Task list and links: `docs/epic-6/tasks.md`.

Source: [Epic 6: Coupons](https://app.clickup.com/t/123nktk1171) in ClickUp (6 stories, 20 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-6/` on 2026-12-17. Decisions D1 to D20 were settled with the user in a grilling session on 2026-12-17 (questions Q1 to Q20; decision Dn answers question Qn). Each story spec lists the ClickUp criteria word for word and the criteria as decided.

## Depends on Epic 5

Epic 6 plugs into the Epic 5 payment request, approval, rejection, owner cancel and invoice (`modules/Payments`, `docs/epic-5/`). `payment_requests` and `invoices` already store `price`, `discount` (always 0 in Epic 5) and `total`.

**Epic 5 changes needed (D13), not made yet; no Epic 5 file is edited until the user confirms:**

- One new migration makes four Epic 5 columns nullable: `payment_requests.method_id`, `payment_requests.method`, `payment_requests.proof_path` and `invoices.method_name`.
- `InvoiceService` copies a null method name; the invoice PDF hides the method row when there is no method; `PaymentRequestResource` and `AdminPaymentRequestResource` return `method: null`.
- The payment request submit takes an optional coupon and drops the proof and method only when the total is 0.
- Approval confirms the coupon use; rejection and owner cancel release it, each inside its existing transaction.
- Requests and invoices freeze the coupon code and the discount type and value (D8).

## What we build

- Partners the Admin manages (E6-01).
- Coupon batches with unique codes, CSV download of a batch (E6-02).
- The coupon on a purchase request, its checks and the price with discount; a check preview (E6-03).
- Reserve at submit, confirm at approval, release at rejection or cancel, safe under concurrent use (E6-04).
- The Admin coupon dashboard (E6-05).
- Full-discount requests without proof or method, still approved by the Admin, with a zero invoice (E6-06).

Not in this epic: partner login (Release 1 has none); coupon notifications (D19); deleting batches or coupons (D10); combining coupons; coupons on Admin gifts.

## Decisions and why

| Decision | Choice | Why | Rejected |
|---|---|---|---|
| Terms (D1) | GLOSSARY.md gets **Partner**, **Coupon** (one redeemable code), **Coupon batch** (coupons made at once for a partner) and **Coupon use** (reserved, confirmed or released). | ClickUp says "coupon" and "code" for the same thing. | "Code" as a separate term. |
| Limits (D2) | Each batch sets uses per coupon (default 1, at least 1). One User may use a given coupon once. Reserved and confirmed uses count against both limits; released uses do not. | One rule for E6-02 "times each code can be used" and E6-03 "limit per user" and "has not used this code before". | A per-user limit above 1. |
| Money (D3) | Prices are whole EGP. A percentage (1 to 100) discount is rounded to the nearest whole EGP (half up). A fixed amount (at least 1 EGP) is capped at the price. The discount is never above the price; the total is never below 0. A total of 0 follows the full-discount flow (D13). | Prices and totals are whole EGP integers since Epic 4 and 5. | Fractional amounts. |
| Code format (D4) | A coupon is 3 capital letters plus 6 to 12 random digits (default 6). Unique across the platform, also when batches share a prefix. Entry ignores case and spaces. A batch holds 1 to 10,000 coupons, all made in one transaction; a collision makes a new code. | ClickUp E6-02; 10,000 keeps one transaction short. | Letters in the random part; a queued generator. |
| Wrong attempts (D5) | 5 wrong codes per User in 15 minutes, then 429 until the window ends. Only wrong codes count (unknown, not valid, expired, wrong package, used up); a right code does not. Uses the existing throttle helper. The submit and the check preview share one counter (D14). | Stops code guessing. | Counting every attempt. |
| Error messages (D6) | Four 422 errors: `coupons.invalid` (unknown, disabled or not started; one text, so an unknown code is not revealed), `coupons.expired`, `coupons.wrong_package`, `coupons.used_up` (no uses left, or this User already holds a reserved or confirmed use). | The user needs to know what to fix; D5 keeps guessing slow. | One generic error. |
| Packages (D7) | A batch lists at least one package. No "all packages" option; a new package is never included by accident. | Partner deals name packages. | An "all packages" wildcard. |
| Frozen terms (D8) | The request freezes the coupon code and the discount type and value, next to the frozen package terms. The invoice shows the coupon code and a discount line, without the partner name. Later batch edits never change an existing request or invoice. | Same rule as the Epic 5 frozen package terms. | Reading the live batch. |
| Reservation (D9) | A use is reserved when the request is submitted, confirmed when the Admin approves, and released when the Admin rejects or the owner cancels. A reserved use is honoured at approval even if the batch has ended or was disabled since. | ClickUp E6-04; cancel (Epic 5) also frees the use. | Expiring reservations. |
| Editing a batch (D10) | After creation only the name and the end date can change (same date rules, D17). Discount, packages, limits, quantity, prefix and digits are fixed. The Admin can disable a batch or a single coupon: no new uses, reserved and used uses stay. No delete. | Codes are already handed out. | Editing terms; deleting. |
| Partners (D11) | A partner has a name (required, unique, not translated), an optional contact name, phone, email and note, and a hidden flag. Hiding stops new batches; existing coupons keep working. The partner shows its batches and coupon counts by status. | ClickUp E6-01. | Translated names. |
| Dashboard (D12) | Coupon status, first match wins: used, reserved, disabled, expired (from the end date, not stored), unused; a used coupon stays counted as used after it is disabled. A coupon's detail shows each use with the User (name, email, mobile), the request and the times. Paged list, filters partner, batch and status, counts by status. | ClickUp E6-05; a partner has no login in Release 1. | A stored expired status. |
| Zero total (D13) | With a total of 0 the request needs no proof and no method; sending either gets 422. A request with a total above 0 still needs both (422 without). The Admin still approves. Approval issues the invoice with its number, a discount equal to the price and a total of 0. Four Epic 5 columns become nullable (see "Depends on Epic 5"); the PDF hides the method row; the resources return `method: null`; the notifications and mail show a total of 0. | ClickUp E6-06. | A fake "free" payment method. |
| Permissions and preview (D14) | Admin API under `admin/` with new permissions `coupons.view` and `coupons.manage`, held by Super Admin and the payments officer role (مسؤول مدفوعات) only; `permissions:sync` adds them to that role. `POST /me/coupons/check` takes a package and a code and returns price, discount and total; it reserves nothing and shares the D5 counter. | Coupons belong with payments. | Other roles. |
| Reuse after release (D15) | A User whose use was released (rejected or cancelled) may use the same coupon again. | Only reserved and confirmed uses block (D2). | Blocking forever. |
| CSV download (D16) | The Admin downloads one batch's coupons as CSV (code and status), streamed by Laravel, no new package, behind `coupons.manage`. Every download is audited (who, which batch, when). | The Admin hands codes to the partner; the file holds every code of the batch. | An unaudited export. |
| Dates (D17) | Batch start and end are Cairo dates; the end counts to 23:59:59 Cairo time. Start on or before end; the end is not in the past at creation or when extended. | Cairo day rule of the platform. | UTC dates. |
| Audit (D18) | Audited: partner created, edited, hidden and shown; batch created, edited and disabled; coupon disabled; batch CSV downloaded. A coupon use has no audit entry of its own; the `payment.*` entries carry the coupon code. | One trail for payments. | An entry per use. |
| Notifications (D19) | Coupons send no notifications of their own. "Payment confirmed" and "payment rejected" stay as they are and show the total after discount. | Nothing new to tell. | A coupon notification. |
| Module (D20) | New module `modules/Coupons` (partners, batches, coupons, uses). Payments calls one interface on it: check, reserve, confirm, release. Coupons never reads or writes payment requests. | Clear seam; Payments stays the owner of the request. | Coupons inside Payments. |