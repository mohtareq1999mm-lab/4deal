# E4-02 Package rights

ClickUp: [E4-02 Package rights](https://app.clickup.com/t/123nktk1181) (pulled 2026-12-15). Priority: P0. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want to choose what each package allows, so that packages differ in value.

## Acceptance criteria (word for word)

1. Rights per package: how many of its ads may appear on the home page, showing at the top of a category, showing in related ads, and which restricted categories it unlocks.
2. Top of category has no limit per package.
3. Rights apply only to ads under an active subscription.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-02-BE | [123nktk11cn](https://app.clickup.com/t/123nktk11cn) | Rights per package: home page count, top of category, related ads, unlocked categories |
| E4-02-FE | [123nktk11cp](https://app.clickup.com/t/123nktk11cp) | Rights screen in package management |
| E4-02-TEST | [123nktk11cq](https://app.clickup.com/t/123nktk11cq) | Rights apply only to ads under an active subscription |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-02-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D3, D21, D22 in [PLAN.md](PLAN.md).

- Home page: the owner switches "Show on home page" per paid ad, up to the package's number per subscription, only while the ad is live and the subscription active. Off frees the place at once; a stopped ad frees it automatically.
- Top of category and related ads: yes or no per package; top of category covers every live ad of the subscription.
- Unlocks: a list of restricted category ids, each covering its subtree.
- Media limits: `max_images_per_ad` and `max_videos_per_ad` per package, optionally per ad number. Precedence for a paid ad: ad number limit, package default, category field, settings. Count only; size from category or settings.
- All rights and limits are copied into the subscription at grant. Epic 4 stores and exposes them; Epic 7 does the placement.
