# Epic 9: Reviews and reports

ClickUp: [Epic 9: Reviews and reports](https://app.clickup.com/t/123nktk1174) (pulled 2026-12-20). Wave 6, priority P1, teams BE, FE, UI.

Buyers who contacted an advertiser can rate the ad and the advertiser, and any user can report a harmful ad.

Status: pulled from ClickUp and grilled 2026-12-20, decisions D1 to D24 in [PLAN.md](PLAN.md). GitHub spec and tickets created and ClickUp updated 2026-12-20. Built on `epic-9` 2026-12-21 (D25 and D26 added at the epic review), not merged; see [IMPLEMENTATION.md](IMPLEMENTATION.md). Pointer lines to Epic 9 were added in the Epic 3 and Epic 7 docs (listed in PLAN.md). Each story file lists the ClickUp criteria word for word, the criteria as decided and the test cases.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E9-01 | Review an ad and its advertiser | P1 | sprint-9 | [E9-01-review-an-ad.md](E9-01-review-an-ad.md) |
| E9-02 | Review moderation | P1 | sprint-10 | [E9-02-review-moderation.md](E9-02-review-moderation.md) |
| E9-03 | Ratings and counts | P1 | sprint-10 | [E9-03-ratings-and-counts.md](E9-03-ratings-and-counts.md) |
| E9-04 | Report an ad | P1 | sprint-10 | [E9-04-report-an-ad.md](E9-04-report-an-ad.md) |
| E9-05 | Handle reports | P1 | sprint-10 | [E9-05-handle-reports.md](E9-05-handle-reports.md) |

All stories: decision status Confirmed. 5 stories, 18 sub-tasks. ClickUp links are in [tasks.md](tasks.md).

## GitHub

Spec #125. Tickets, all `ready-for-agent`, sub-issues of #125:

| Ticket | Work | Stories | Blocked by |
|---|---|---|---|
| #126 | Permissions and the ads reviewer grant | E9-05 | |
| #127 | Write, edit and my-review | E9-01 | |
| #128 | Review moderation, ad counts and advertiser rating | E9-02, E9-03 | #126, #127 |
| #129 | Rating box and public review list | E9-01 | #128 |
| #130 | Report reasons and reporting an ad | E9-04 | #126 |
| #131 | Report queue: dismiss and suspend from a report | E9-05 | #130 |
| #132 | Purge clean-up of reviews and reports | E9-03, E9-05 | #128, #130 |
| #133 | Epic close | all | #126 to #132 |

## What earlier epics already built

- Contact events: "show number" writes an `ad_contact_events` row with type `reveal` (Epic 3 D34); `ads:purge` removes them.
- `AdPurged($adId)` after the purge commits (Epic 3 D15); Epic 9 listens to it.
- `SuspensionService::suspend` with a reason and mode `correction` or `final`, permission `ads.suspend` (E3-08).
- `ads.good_review_count` and `ads.rating_average` (0), in the search index, used by the `good_reviews` sort (Epic 7 D9); the ad page `rating` box with null stars (Epic 7 D12).
- `permissions:sync` default-role grant with the missing-role warning (Epic 8 D23, D24).
