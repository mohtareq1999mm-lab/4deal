# Epic 2: Categories and dynamic fields

Source: ClickUp, space 4Deal, list "List" (folder hidden). Read 2026-12-06. 7 stories, 27 sub-tasks, all status Open, all tagged `confirmed`, wave 1.

Plan: `PLAN.md`. Build runbook: `IMPLEMENTATION.md`.

Epic task: [Epic 2: Categories and dynamic fields](https://app.clickup.com/t/123nktk116x), priority high, tags `epic-2`, `wave-1`. Description: "The Admin builds the category tree and the fields each category asks for; every ad form, search filter and ad page is generated from that setup. Wave 1, priority P0, teams BE, FE, UI."

Assignees (set 2026-12-07): BE and TEST sub-tasks Eyad Osama and Mohamed Tareq; FE sub-tasks not assigned yet (see below); UI sub-tasks Esraa Mohamed; stories get the people of their teams. Story and FE and UI sub-task descriptions in ClickUp carry the confirmed rules and the frontend contract.

## Cases handed to later epics (PLAN.md D33)

Behaviour that needs real ads, search or expiry is specified here with `TC-E2-...` ids and must be automated by the owning story:

| Owning story | Cases |
|---|---|
| E3-02 Review queue | TC-E2-01-30 (pending ad in a hidden category is approved) |
| E3-04 Edit a live ad | TC-E2-01-31, TC-E2-04-11, TC-E2-06-07, 08, 12 |
| E3-05 Pause, resume and delete | TC-E2-01-31 |
| E3-06 Resubmit a rejected ad | TC-E2-01-31 |
| [E3-03 Free allowance](https://app.clickup.com/t/123nktk117r) (its FE sub-task resubmits an expired free ad) | renewal refusal in TC-E2-01-31: resubmitting an expired ad must call `assertCanReceiveNewAd` |
| E3-07 Admin moves an ad to another category | TC-E2-01-33, TC-E2-06-12; must replace `NoCategoryUsage` (D6) |
| [E4-08 Scheduled expiry](https://app.clickup.com/t/123nktk1187) | TC-E2-01-29 (ads under a hidden category expire on their normal date) |
| Ad page (E7-07) | TC-E2-01-32 |
| E7-02 Search, E7-03 Filters, E7-04 Category page | TC-E2-01-27, 28, 34, TC-E2-07-10 |
| Epic 7 frontend (ad cards) | TC-E2-04-12 (cover shown on ad cards) |
| E2-03 field setup by the Admin, in the panel | TC-E2-07-09 (street, building and apartment added as short text fields) |

## [E2-01 Manage categories](https://app.clickup.com/t/123nktk117f)

Spec: [E2-01-manage-categories.md](E2-01-manage-categories.md). Priority: high (P0). Sprint: 2. Stage: S4.
Note: criterion 1 updated in ClickUp on 2026-12-07 to "any depth" (was "two levels").

| Sub-task | Sprint |
|---|---|
| [E2-01-BE Category tree API with any depth, move, hide, reorder and category image](https://app.clickup.com/t/123nktk11am) | 2 |
| [E2-01-FE Category management screen with image upload](https://app.clickup.com/t/123nktk11an) | 2 |
| [E2-01-UI Category tree screen](https://app.clickup.com/t/123nktk11ap) | 2 |
| [E2-01-TEST Create, move, hide; a category with ads cannot be removed](https://app.clickup.com/t/123nktk11aq) | 2 |

## [E2-02 Field type library](https://app.clickup.com/t/123nktk117g)

Spec: [E2-02-field-type-library.md](E2-02-field-type-library.md). Priority: high (P0). Sprint: 2. Stages: S3, S8.

| Sub-task | Sprint |
|---|---|
| [E2-02-BE Types table, validation rule per type](https://app.clickup.com/t/123nktk11ar) | 2 |
| [E2-02-FE Render each type in forms and on the ad page](https://app.clickup.com/t/123nktk11at) | 2 |
| [E2-02-UI One component per type](https://app.clickup.com/t/123nktk11au) | 2 |
| [E2-02-TEST Each type saves, validates and displays correctly](https://app.clickup.com/t/123nktk11av) | 2 |

## [E2-03 Add a field to a category](https://app.clickup.com/t/123nktk117h)

Spec: [E2-03-add-a-field-to-a-category.md](E2-03-add-a-field-to-a-category.md). Priority: high (P0). Sprint: 2. Stage: S5.

| Sub-task | Sprint |
|---|---|
| [E2-03-BE Category fields and options API, per-category settings](https://app.clickup.com/t/123nktk11aw) | 2 |
| [E2-03-FE Field builder screen and the dynamic ad form](https://app.clickup.com/t/123nktk11ax) | 2 |
| [E2-03-UI Field builder and form layouts](https://app.clickup.com/t/123nktk11ay) | 2 |
| [E2-03-TEST Same type with different labels in two categories; required and filter flags](https://app.clickup.com/t/123nktk11az) | 2 |

## [E2-04 Image and video fields](https://app.clickup.com/t/123nktk117j)

Spec: [E2-04-image-and-video-fields.md](E2-04-image-and-video-fields.md). Priority: high (P0). Sprint: 2. Stage: S7.

| Sub-task | Sprint |
|---|---|
| [E2-04-BE Limits per category with defaults from settings, upload checks](https://app.clickup.com/t/123nktk11b0) | 2 |
| [E2-04-FE Uploader that shows the limits, video link input](https://app.clickup.com/t/123nktk11b1) | 2 |
| [E2-04-UI Uploader and cover image behavior](https://app.clickup.com/t/123nktk11b2) | 2 |
| [E2-04-TEST Too many files, too large, wrong type, video link](https://app.clickup.com/t/123nktk11b3) | 2 |

## [E2-05 Subcategories inherit fields](https://app.clickup.com/t/123nktk117k)

Spec: [E2-05-subcategories-inherit-fields.md](E2-05-subcategories-inherit-fields.md). Priority: high (P0). Sprint: 2. Stage: S6.

| Sub-task | Sprint |
|---|---|
| [E2-05-BE Resolve inherited plus own fields](https://app.clickup.com/t/123nktk11b4) | 2 |
| [E2-05-FE Show merged fields in the form](https://app.clickup.com/t/123nktk11b5) | 2 |
| [E2-05-TEST A parent change reaches its subcategories](https://app.clickup.com/t/123nktk11b6) | 2 |

## [E2-06 Field changes never break ads](https://app.clickup.com/t/123nktk117m)

Spec: [E2-06-field-changes-never-break-ads.md](E2-06-field-changes-never-break-ads.md). Priority: high (P0). Sprint: 3. Stages: S5, S8.

| Sub-task | Sprint |
|---|---|
| [E2-06-BE Keep saved values when fields change; hide removed fields](https://app.clickup.com/t/123nktk11b7) | 3 |
| [E2-06-FE Ask for new required fields at the next edit](https://app.clickup.com/t/123nktk11b8) | 3 |
| [E2-06-TEST Add, remove and rename a field while ads are live](https://app.clickup.com/t/123nktk11b9) | 3 |

## [E2-07 Locations](https://app.clickup.com/t/123nktk117n)

Spec: [E2-07-locations.md](E2-07-locations.md). Priority: normal (P1). Sprint: 3. Stage: S9.

| Sub-task | Sprint |
|---|---|
| [E2-07-BE Location tree API and Admin management](https://app.clickup.com/t/123nktk11ba) | 3 |
| [E2-07-FE Location picker in the account and ad form](https://app.clickup.com/t/123nktk11bb) | 3 |
| [E2-07-UI Picker design](https://app.clickup.com/t/123nktk11bc) | 3 |
| [E2-07-TEST Pick, change and filter by location](https://app.clickup.com/t/123nktk11bd) | 3 |
