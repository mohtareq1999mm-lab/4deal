# Epic 3: Ads and moderation

ClickUp: https://app.clickup.com/t/123nktk116y (pulled 2026-12-08). Wave 2, priority P0, teams BE, FE, UI.

The core product: users post ads, the Admin approves them, and visitors see only approved content. An ad is always in one state: pending review, live, paused, rejected, expired, suspended by the Admin or deleted.

Plan: [PLAN.md](PLAN.md) (decisions D1 to D45, with [Key decisions explained](PLAN.md#key-decisions-explained)). Build runbook: [IMPLEMENTATION.md](IMPLEMENTATION.md). Tasks and links: [tasks.md](tasks.md). Grilling settled 2026-12-14; E3-03, E3-04 and E3-05 changed to the slot model.

## Stories

| Id | Story | Priority | Sprint | File |
|---|---|---|---|---|
| E3-01 | Create an ad | P0 | sprint-3 | [E3-01-create-an-ad.md](E3-01-create-an-ad.md) |
| E3-02 | Review queue | P0 | sprint-3 | [E3-02-review-queue.md](E3-02-review-queue.md) |
| E3-03 | Free allowance | P0 | sprint-3 | [E3-03-free-allowance.md](E3-03-free-allowance.md) |
| E3-04 | Edit a live ad | P0 | sprint-4 | [E3-04-edit-a-live-ad.md](E3-04-edit-a-live-ad.md) |
| E3-05 | Pause, resume and delete | P0 | sprint-4 | [E3-05-pause-resume-and-delete.md](E3-05-pause-resume-and-delete.md) |
| E3-06 | Resubmit a rejected ad | P0 | sprint-4 | [E3-06-resubmit-a-rejected-ad.md](E3-06-resubmit-a-rejected-ad.md) |
| E3-07 | Admin moves an ad to another category | P1 | sprint-4 | [E3-07-admin-moves-ad-category.md](E3-07-admin-moves-ad-category.md) |
| E3-08 | Admin suspends an ad | P1 | sprint-4 | [E3-08-admin-suspends-an-ad.md](E3-08-admin-suspends-an-ad.md) |
| E3-09 | Reveal contact details | P0 | sprint-4 | [E3-09-reveal-contact-details.md](E3-09-reveal-contact-details.md) |
| E3-10 | Ad address | P1 | sprint-4 | [E3-10-ad-address.md](E3-10-ad-address.md) |

All stories: status Open, decision status Confirmed, no assignees yet.

TEST subtasks are peer tests: they must be run by someone other than the author. Write test cases first (TC-E3-NN-01 ...), attach evidence, record result.
