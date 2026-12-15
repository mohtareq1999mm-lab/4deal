# Epic 3: Ads and moderation

Source: ClickUp, space 4Deal, list "List" (folder hidden). Pulled 2026-12-08, checked unchanged 2026-12-13. 10 stories, 35 sub-tasks, all status Open, all tagged `confirmed`, wave 2.

Plan: `PLAN.md`. Build runbook: `IMPLEMENTATION.md`.

Epic task: [Epic 3: Ads and moderation](https://app.clickup.com/t/123nktk116y), priority high, tags `epic-3`, `wave-2`. Description: "The core product: users post ads, the Admin approves them, and visitors see only approved content. Wave 2, priority P0, teams BE, FE, UI. An ad is always in one state: pending review, live, paused, rejected, expired, suspended by the Admin or deleted."

Assignees: none yet in ClickUp. Planned: BE and TEST sub-tasks Mohamed Tareq and Eyad Osama; FE sub-tasks Karim Naser; UI sub-tasks Esraa Mohamed.

Changed by the grilling (2026-12-14): E3-03, E3-04 and E3-05 follow the slot model ([Key decisions explained](PLAN.md#key-decisions-explained)); their ClickUp text must be rewritten after confirmation.

## Cases taken over from Epic 2 (Epic 2 PLAN.md D33)

| Owning story | Cases |
|---|---|
| E3-02 Review queue | TC-E2-01-30 (pending ad in a hidden category is approved) |
| E3-03 Free allowance | TC-E2-01-29 (ads under a hidden category expire normally; expiry is built in Epic 3), TC-E2-01-31 (renewal in a hidden category is refused) |
| E3-04 Edit a live ad | TC-E2-01-31, TC-E2-04-11, TC-E2-06-07, 08, 12 |
| E3-05 Pause, resume and delete | TC-E2-01-31, TC-E2-01-32 |
| E3-06 Resubmit a rejected ad | TC-E2-01-31 |
| E3-07 Admin moves an ad to another category | TC-E2-01-33, TC-E2-06-12; replace `NoCategoryUsage` |
| E3-01 Create an ad | TC-E2-07-10 (manual, with Epic 7 filters); extend `UserLocationUsage` |

## Cases handed to later epics (PLAN.md D45)

| Owning epic | Cases |
|---|---|
| Packages epic | Subscription source and the free-or-subscription choice (E3-01 criterion 3); per-package media limits; delete package ads 7 days after a subscription ends without renewal |
| Epic 7 | Date behind the "New" badge; reindex on `AdMoved`, `AdExpired`, `AdPurged`, status changes and `CategorySubtreeMoved` |
| Epic 9 | Listen to `AdPurged` and remove the ad's reviews; stars stay stored |

## [E3-01 Create an ad](https://app.clickup.com/t/123nktk117p)

Spec: [E3-01-create-an-ad.md](E3-01-create-an-ad.md). Priority: high (P0). Sprint: 3. Stages: S3, S4.

| Sub-task | Sprint |
|---|---|
| [E3-01-BE Ad creation, validation by category fields, media, per-ad contact settings](https://app.clickup.com/t/123nktk11be) | 3 |
| [E3-01-FE Ad form built from the category's fields](https://app.clickup.com/t/123nktk11bf) | 3 |
| [E3-01-UI Ad form design in both languages](https://app.clickup.com/t/123nktk11bg) | 3 |
| [E3-01-TEST Required fields, media limits, contact show or hide, ad enters pending review](https://app.clickup.com/t/123nktk11bh) | 3 |

## [E3-02 Review queue](https://app.clickup.com/t/123nktk117q)

Spec: [E3-02-review-queue.md](E3-02-review-queue.md). Priority: high (P0). Sprint: 3. Stages: S5, S7.

| Sub-task | Sprint |
|---|---|
| [E3-02-BE Review queue, approve, reject with reason, allowance returned on rejection](https://app.clickup.com/t/123nktk11bj) | 3 |
| [E3-02-FE Review screen with filters](https://app.clickup.com/t/123nktk11bk) | 3 |
| [E3-02-UI Review screen design](https://app.clickup.com/t/123nktk11bm) | 3 |
| [E3-02-TEST Approve, reject, notification sent, audit entry written](https://app.clickup.com/t/123nktk11bn) | 3 |

## [E3-03 Free allowance](https://app.clickup.com/t/123nktk117r)

Spec: [E3-03-free-allowance.md](E3-03-free-allowance.md). Priority: high (P0). Sprint: 3. Stages: S2, S4, S8. Changed by the slot model.

| Sub-task | Sprint |
|---|---|
| [E3-03-BE Free allowance rules, cycle from registration date, reopening of places](https://app.clickup.com/t/123nktk11bp) | 3 |
| [E3-03-FE Allowance display, resubmit an expired free ad](https://app.clickup.com/t/123nktk11bq) | 3 |
| [E3-03-UI Allowance and expired-ad screens](https://app.clickup.com/t/123nktk11br) | 3 |
| [E3-03-TEST Cycle boundaries, expiry, reopening, no new ad used on resubmit](https://app.clickup.com/t/123nktk11bt) | 3 |

## [E3-04 Edit a live ad](https://app.clickup.com/t/123nktk117t)

Spec: [E3-04-edit-a-live-ad.md](E3-04-edit-a-live-ad.md). Priority: high (P0). Sprint: 4. Stage: S7. Changed by the slot model (replacement).

| Sub-task | Sprint |
|---|---|
| [E3-04-BE Keep a pending edit apart from the live version](https://app.clickup.com/t/123nktk11bu) | 4 |
| [E3-04-FE Edit screen and a "waiting for approval" label](https://app.clickup.com/t/123nktk11bv) | 4 |
| [E3-04-UI Edit states design](https://app.clickup.com/t/123nktk11bw) | 4 |
| [E3-04-TEST Visitors see the old version until approval; a rejected edit keeps the live version](https://app.clickup.com/t/123nktk11bx) | 4 |

## [E3-05 Pause, resume and delete](https://app.clickup.com/t/123nktk117u)

Spec: [E3-05-pause-resume-and-delete.md](E3-05-pause-resume-and-delete.md). Priority: high (P0). Sprint: 4. Stage: S8. Changed by the slot model (delete only never-approved ads).

| Sub-task | Sprint |
|---|---|
| [E3-05-BE Pause and resume; clocks keep running; soft delete by the owner; automatic permanent removal after one month, with images and reviews](https://app.clickup.com/t/123nktk11by) | 4 |
| [E3-05-FE Pause, resume and delete actions](https://app.clickup.com/t/123nktk11bz) | 4 |
| [E3-05-TEST Paused ad hidden; clocks unaffected; delete rules; removal after one month](https://app.clickup.com/t/123nktk11c0) | 4 |

## [E3-06 Resubmit a rejected ad](https://app.clickup.com/t/123nktk117v)

Spec: [E3-06-resubmit-a-rejected-ad.md](E3-06-resubmit-a-rejected-ad.md). Priority: high (P0). Sprint: 4. Stage: S7.

| Sub-task | Sprint |
|---|---|
| [E3-06-BE Resubmission using the returned allowance](https://app.clickup.com/t/123nktk11c1) | 4 |
| [E3-06-FE Show the rejection reason and the edit action](https://app.clickup.com/t/123nktk11c2) | 4 |
| [E3-06-TEST Reject, edit, resend; the allowance count stays correct](https://app.clickup.com/t/123nktk11c3) | 4 |

## [E3-07 Admin moves an ad to another category](https://app.clickup.com/t/123nktk117w)

Spec: [E3-07-admin-moves-ad-category.md](E3-07-admin-moves-ad-category.md). Priority: normal (P1). Sprint: 4. Stages: S2, S10.

| Sub-task | Sprint |
|---|---|
| [E3-07-BE Change category, keep and hide old values, notify the owner, audit](https://app.clickup.com/t/123nktk11c4) | 4 |
| [E3-07-FE Move action in the Admin ad screen](https://app.clickup.com/t/123nktk11c5) | 4 |
| [E3-07-TEST Ad stays live; old values kept; new required fields requested at the next edit](https://app.clickup.com/t/123nktk11c6) | 4 |

## [E3-08 Admin suspends an ad](https://app.clickup.com/t/123nktk117x)

Spec: [E3-08-admin-suspends-an-ad.md](E3-08-admin-suspends-an-ad.md). Priority: normal (P1). Sprint: 4. Stage: S9.

| Sub-task | Sprint |
|---|---|
| [E3-08-BE Suspend with reason, Admin-only reinstate, notification, audit](https://app.clickup.com/t/123nktk11c7) | 4 |
| [E3-08-FE Suspend and reinstate actions, reason shown to the owner](https://app.clickup.com/t/123nktk11c8) | 4 |
| [E3-08-TEST Owner cannot reinstate; allowance is not returned](https://app.clickup.com/t/123nktk11c9) | 4 |

## [E3-09 Reveal contact details](https://app.clickup.com/t/123nktk117y)

Spec: [E3-09-reveal-contact-details.md](E3-09-reveal-contact-details.md). Priority: high (P0). Sprint: 4. Stage: S6.

| Sub-task | Sprint |
|---|---|
| [E3-09-BE Contact endpoint for logged-in users only; reveal and click events](https://app.clickup.com/t/123nktk11ca) | 4 |
| [E3-09-FE Login then return to the same ad; reveal, WhatsApp and call buttons](https://app.clickup.com/t/123nktk11cb) | 4 |
| [E3-09-UI Contact box design](https://app.clickup.com/t/123nktk11cc) | 4 |
| [E3-09-TEST Contact absent from page and API for logged-out visitors (security); events recorded](https://app.clickup.com/t/123nktk11cd) | 4 |

## [E3-10 Ad address](https://app.clickup.com/t/123nktk117z)

Spec: [E3-10-ad-address.md](E3-10-ad-address.md). Priority: normal (P1). Sprint: 4. Stage: S6.

| Sub-task | Sprint |
|---|---|
| [E3-10-BE Slug generation with ad number, redirect from old addresses](https://app.clickup.com/t/123nktk11ce) | 4 |
| [E3-10-FE Ad routes by slug](https://app.clickup.com/t/123nktk11cf) | 4 |
| [E3-10-TEST Title change keeps the old link working; Arabic titles produce valid links](https://app.clickup.com/t/123nktk11cg) | 4 |

Status 2026-12-15: the 20 BE and TEST sub-tasks are `completed` in ClickUp (PR #52 merged, CI green). The epic and its 10 stories are `in progress` until the FE and UI sub-tasks are done.
