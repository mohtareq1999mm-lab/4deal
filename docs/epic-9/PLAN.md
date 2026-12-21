# Epic 9 (Reviews and reports): Plan

Status: **confirmed 2026-12-20**. Not built. GitHub: spec #125, tickets #126 to #133 (2026-12-20). ClickUp: descriptions, assignees and GitHub links updated 2026-12-20. Branch: `epic-9`, from `main` at `2f6d306` (Epics 1 to 8 and 11 merged; `dev` holds the same code).

Story specs: `docs/epic-9/E9-NN-*.md`. Task list and links: `docs/epic-9/tasks.md`.

Source: [Epic 9: Reviews and reports](https://app.clickup.com/t/123nktk1174) in ClickUp (5 stories, 18 sub-tasks, all tagged `confirmed`), pulled into `docs/epic-9/` on 2026-12-20. Decisions D1 to D24 were settled with the user in a grilling session on 2026-12-20 (questions Q1 to Q31). The decision numbers do not follow the question numbers; each decision names its questions. Each story spec lists the ClickUp criteria word for word and the criteria as decided.

## Depends on earlier epics

- Epic 1: the audit log, notifications (database and mail channels), roles, `permissions:sync` and `AuthorizationSeeder`.
- Epic 3: the ad and its states; contact events (`ad_contact_events`, type `reveal` for "show number", D34); `SuspensionService::suspend` (E3-08, modes `correction` and `final`, needs `ads.suspend`); `ads:purge` and `AdPurged($adId)` (D15), which leaves the reviews to this epic; `ads.invalid_state` (409).
- Epic 7: `ads.good_review_count` and `ads.rating_average` (0 until now) in the search index, the `good_reviews` sort (D9); the ad page `rating` box (`ad_stars`, `advertiser_stars`, null until now, D12).
- Epic 8: the default-role grant in `permissions:sync` (D23, D24), reused for D20.

**Epic 3 and 7 changes, approved by the user 2026-12-20: pointer lines only, the text is unchanged.**

- Epic 3: E3-05 criteria as decided 4 and 6; PLAN D15.
- Epic 7: E7-05 criteria 3 and criteria as decided 5; E7-07 criteria 2 and criteria as decided 1; PLAN D9 and D12; IMPLEMENTATION #105 row and the "Review columns are 0" known limit.
- GLOSSARY: new terms Review, Advertiser rating, Report, Report reason, Report outcome. "Good review" is unchanged.
- Epic 1, 2, 4, 5, 6 and 8: no change.

## What we build

- Reviews of an ad and its advertiser by users who revealed the number (E9-01).
- Admin moderation of reviews, one by one and in bulk (E9-02).
- Stored ad numbers and advertiser ratings, sent to the search engine; review clean-up at purge (E9-03).
- Reports of an ad with Admin-managed reasons (E9-04).
- The Admin report queue: dismiss, or suspend the ad (E9-05).
- New permissions and the ads reviewer grant (D20).

Not in this epic (D22): advertiser replies to reviews, reporting a review, helpful-votes on reviews, the Admin editing review text, a public advertiser page, notifying the advertiser of new reviews (Epic 10), notifying the reporter.

## Decisions and why

| Decision | Choice | Why | Rejected |
|---|---|---|---|
| Modules (D1) | Two new modules: `modules/Reviews` and `modules/Reports`. They share only the ad. (Q1) | Each has its own states, queue and permissions. | One shared module. |
| Who may review (D2) | A user may review an ad only if they have a `reveal` contact event on that ad, at any time. The owner never reviews their own ad. One review per user per ad. A reveal is not proof of a purchase; moderation is the only protection in Release 1. (Q2) | Call and WhatsApp need a reveal first, so `reveal` alone is enough. | Proof of purchase. |
| Ad state for a new review (D3) | Published (live), expired and paused ads accept a review. Suspended and deleted ads refuse with `ads.invalid_state` (409). (Q3) | A buyer may rate after the ad expired. | Live ads only. |
| Review content (D4) | Ad stars 1 to 5, required. Advertiser stars 1 to 5, optional. Comment optional, plain text, at most 1000 characters. (Q5) | ClickUp E9-01. | |
| Reviewer edits (D5) | The reviewer edits their one review at any time. Any edit of an approved review sends it back to pending and takes it out of the counts until approved again. Editing a rejected review resubmits it. Editing a pending review updates it in place (no new queue item). The reviewer cannot delete a review. (Q4, Q28) | ClickUp E9-02 criterion 2. | Delete by the reviewer. |
| Moderation (D6) | Every review, text included, is pending until the Admin approves or rejects it; there is no number setting. Only approved reviews show and count. The Admin cannot edit the text. A rejection needs a reason of 10 to 500 characters that tells the reviewer what to change. Every decision is audited with the status change, the reason and the review id, never the comment text. (Q11, Q23, Q24, Q30) | Purged text must not survive in the audit log (D11). | Auto-approving star-only reviews. |
| Bulk actions (D7) | Bulk approve and bulk reject take a list of at most 100 review ids. Ids that are not pending are skipped. The response lists `done` and `skipped` ids. A bulk rejection uses one reason for the batch (same rule as D6) and writes one audit entry per review. (Q11) | ClickUp E9-02. | All-or-nothing. |
| Notifications (D8) | A rejection notifies the reviewer on the database and mail channels with the reason (Epic 11 notification rules). Approval sends nothing. The advertiser is not notified of new reviews. (Q6) | The reviewer must know what to change. | Notifying the advertiser (Epic 10). |
| Ad numbers (D9) | New column `ads.review_count`. On every approve, reject or edit, `review_count`, `good_review_count` (4 and 5 stars) and `rating_average` are recomputed in full from the ad's approved reviews (no `+1`/`-1`), then the ad is reindexed. (Q7) | A full recompute cannot drift under races. | Incremental counters. |
| Advertiser rating (D10) | The Reviews module keeps an `advertiser_ratings` table (advertiser user id, average, count), recomputed from the approved reviews that have advertiser stars, on every change that touches them. Approved reviews on paused, expired or suspended ads still count. (Q8, Q21) | Keeps ratings out of the Identity `users` table. | A column on `users`. |
| Purge (D11) | On `AdPurged`, the ad's review rows keep the advertiser id and the advertiser stars; the ad id, the ad stars and the comment are cleared. The advertiser rating is unchanged. The ad's reports are removed; their audit entries stay. (Q8, Q27) | "Stars stay as stored numbers, with no text" with no second store. | Deleting the review rows. |
| Rating box (D12) | `rating` on `GET /api/v1/ads/{ad}` becomes `{ad_stars, ad_review_count, advertiser_stars, advertiser_review_count}`. Stars are null when their count is 0. (Q9) | Fills the Epic 7 D12 box. | |
| Public review list (D13) | `GET /api/v1/ads/{ad}/reviews`, no login, paginated, approved reviews only: ad stars, advertiser stars, comment, the reviewer's first name only, the date. Only for a public ad. (Q10) | "Only approved reviews show" needs a place to show them; a first name keeps exposure low. | Full names. |
| My review (D14) | `GET /api/v1/ads/{ad}/my-review` returns the caller's own review in any status, with the rejection reason. 404 when there is none. (Q20) | The reviewer must see why a review was rejected and edit it. | |
| Review queue (D15) | Admin list of reviews, oldest first by default, paginated, filtered by status, ad and date. Each item: review id, ad (id, title, status), reviewer (id, name), advertiser id, both stars, comment, status, rejection reason, dates. Pending reviews on paused, expired or suspended ads can still be moderated. (Q11, Q21, Q25) | | |
| Report reasons (D16) | A `report_reasons` list with Arabic and English names, a sort order and an active flag. The Admin creates, edits and deactivates reasons. A reason in use is never deleted; only active reasons are offered to users. (Q12) | ClickUp E9-04 "a list the Admin manages". | Free-text reasons. |
| Reporting (D17) | Any logged-in user except the owner may report a public ad, with an active reason and an optional note of at most 1000 characters. A second open report by the same user on the same ad is refused with 409. After their report is handled, a user may report again. The number of reports never changes the ad. Report creation is limited to 10 per user per hour; the 11th answers 429. (Q13) | ClickUp E9-04; the limit stops flooding. | Auto-suspending after N reports. |
| Report handling (D18) | A report is `open` or `handled`. A handled report records an outcome, `dismissed` or `ad_suspended`, the handling Admin and an optional Admin note. Suspending from a report calls `SuspensionService::suspend` with a reason and mode and needs `ads.suspend` as well as `reports.handle`; an Admin without `ads.suspend` gets 403 on suspend and can still dismiss. Suspending marks every open report on that ad `handled` with `ad_suspended`, one audit entry per report. Every status change is audited. The reporter is not notified. (Q14, Q18) | Reuses E3-08 with no path around its permission. | |
| Report queue (D19) | Admin list of reports, open first and oldest first by default, paginated, filtered by status, reason and ad. Each item: report id, ad (id, title, status), reason (both languages), note, reporter (id, name), status, outcome, handling Admin, Admin note, dates. When an ad is deleted (soft delete), its open reports stay in the queue with the ad marked deleted, and the Admin dismisses them. (Q26, Q27) | ClickUp E9-05. | |
| Permissions (D20) | New: `reviews.moderate` (review queue and decisions), `reports.handle` (report queue, dismiss; suspend also needs `ads.suspend`), `report_reasons.manage`. Super Admin holds all. `permissions:sync` gives `reviews.moderate` and `reports.handle` to the ads reviewer role (`مراجع إعلانات`) only in the run that first creates them; if the role is not found, sync skips it, prints a warning, writes it to the application log and still succeeds (Epic 8 D23, D24). `AuthorizationSeeder` gives that role `reviews.moderate`, `reports.handle`, `ads.review` and `ads.suspend`, so fresh installs match. On existing installs `ads.review` and `ads.suspend` already exist, so sync cannot grant them: the Super Admin grants them by hand on the Roles screen (deploy step in `commendfile.md`). `report_reasons.manage` and `ads.move` stay with Super Admin only. (Q15, Q17, Q31) | The ads reviewer can work a report through to a suspension. | A new moderator role; granting on every run. |
| Review throttle (D21) | No extra limit for reviews; the general API rate limiter applies. One review per user per ad and the reveal rule already limit them. (Q19) | | A per-hour review limit. |
| Out of scope (D22) | Advertiser replies, reporting a review, helpful-votes, Admin edits of review text. (Q24) | Not in the stories. | |
| Earlier docs (D23) | Pointer lines only in the Epic 3 and Epic 7 docs listed above; their text is unchanged. (Q22) | | Rewriting the old criteria. |
| Glossary (D24) | New terms Review, Advertiser rating, Report, Report reason, Report outcome, with no implementation details. "Good review" stays as it is. (Q29) | | |
| Reviews of a purged ad (D25) | A review whose ad was purged (`ad_id` null, D11) can no longer be approved or rejected: a single decision answers `ads.invalid_state` (409), a bulk decision lists it under `skipped`. It no longer shows in the Admin review queue. The advertiser rating stays unchanged and no email goes out. (epic review, gap A) | A decision after the purge would change the advertiser rating for an ad that no longer exists. | Deciding it anyway. |
| Any suspension closes reports (D26) | Every suspension of an ad, also a direct Epic 3 suspend (E3-08), closes every open report on that ad with outcome `ad_suspended` and one `report.ad_suspended` audit entry each, by the suspending Admin with the suspension reason. Reports listens to the Ads event `AdSuspended` (after commit; it now carries the Admin); Ads does not know Reports. `suspend-ad` still closes them in its own transaction, so the listener finds none left. (epic review, gap B) | Open reports on a suspended ad could only be dismissed, which reads as "no violation". | Reports polling the ad status; Ads calling Reports. |

## Error codes (new)

`reviews.not_eligible` (403, no reveal on this ad), `reviews.own_ad` (403), `reviews.already_exists` (409, use edit instead), `reports.own_ad` (403), `reports.already_open` (409). Reused: `ads.invalid_state` (409), `validation.failed` (422), `http.too_many_requests` (429), `auth.forbidden` (403).

## Audit

Every review approval and rejection (single and bulk, one entry per review), every report status change (dismiss, suspend from a report, one entry per report closed by a suspension) and every report reason create, change and deactivation writes an audit entry with old and new values. Review audit entries never hold the comment text (D6).

## Epic review fixes (#133, 2026-12-21)

D25 and D26 above. Standards review items fixed: one Cairo-date range helper (`BusinessTime::utcRangeOfCairoDates`) for the Ads and Reviews queues; one changed-fields audit helper (`Modules\Audit\Support\ChangedFields`) for report reasons, partners and packages; one Admin ad shape (`AdminAdBriefResource`) for the review and report queues; Ads gives `AdStanding` (owner, status, deleted, revealed) and Reviews owns the "live, expired and paused accept reviews" rule; the review numbers are written by `AdRatingService` and `AdRepository`, then reindexed as before; enums `ContactEventType` and `SuspensionMode`; the public review list validates `per_page` and `page` (422). Not changed: the D20 grant (by design) and item 8 (precedent).

## Known limits (accepted)

- A reveal is not proof of a purchase (D2); moderation is the only protection in Release 1.
- Existing installs need the manual grant of `ads.review` and `ads.suspend` to the ads reviewer role (D20).
