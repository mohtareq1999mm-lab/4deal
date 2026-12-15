# E4-03 Restricted categories

ClickUp: [E4-03 Restricted categories](https://app.clickup.com/t/123nktk1182) (pulled 2026-12-15). Priority: P1. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want some categories open only to subscribers, so that packages are worth paying for.

## Acceptance criteria (word for word)

1. The Admin decides which categories are restricted, when creating or editing a category.
2. Free users cannot post in it; a package that unlocks it lets its ads be posted there.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-03-BE | [123nktk11cr](https://app.clickup.com/t/123nktk11cr) | Restricted flag and the posting check |
| E4-03-FE | [123nktk11ct](https://app.clickup.com/t/123nktk11ct) | Lock message when a free user picks a restricted category |
| E4-03-TEST | [123nktk11cu](https://app.clickup.com/t/123nktk11cu) | Free user is refused by the API; a package that unlocks it can post |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-03-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D5, D10, D30 in [PLAN.md](PLAN.md).

- `restricted` is a flag on any category and covers its subtree; set in the category create and edit screens.
- A package unlocks a category by id, covering its subtree.
- The check runs for new ads, replacements, moves into a package, returns after a renewal and the free resubmit of a paid ad. It never runs for a free renew or a normal resubmit of an ad already in the category. Refusal: 422 `catalog.category_not_postable`.
- Existing ads stay live. An Admin move may put an ad into a restricted category without a subscription.
