# E4-07 Admin gift subscription

ClickUp: [E4-07 Admin gift subscription](https://app.clickup.com/t/123nktk1186) (pulled 2026-12-15). Priority: P1. Teams: BE, FE. Sprint: sprint-5. Decision status: Confirmed.

User story: As an Admin, I want to give a user a package for a period I choose, so that I can reward or help them.

## Acceptance criteria (word for word)

1. The Admin picks a user, a package, a start and an end.
2. It is a normal subscription with the source "Admin gift": no payment request and no invoice.
3. The same rules apply: allowance, rights, and stopping at the end.
4. The gift is audited, and the user gets an in-app notification and an email naming the package.

## Sub-tasks

| Id | ClickUp | Work |
|---|---|---|
| E4-07-BE | [123nktk11d5](https://app.clickup.com/t/123nktk11d5) | Gift subscription with source Admin gift, Admin-set start and end |
| E4-07-FE | [123nktk11d6](https://app.clickup.com/t/123nktk11d6) | Gift screen |
| E4-07-TEST | [123nktk11d7](https://app.clickup.com/t/123nktk11d7) | No payment request or invoice is created; ads stop at the end; audit entry written |

TEST subtasks are peer tests: run by someone other than the author. Write test cases first (TC-E4-07-01 ...), attach evidence, record result.


## Criteria as decided 2026-12-15 (ClickUp rewritten 2026-12-15)

Decisions: D8, D20, D26, D27 in [PLAN.md](PLAN.md).

- The gift runs exactly from the Admin's start date to the Admin's end date; the first-ad and day-8 rules do not apply. Approved before its start, active from it; no ads before its start.
- A confirmation step shows the user, the package and the dates before the gift is granted.
- Notification in the app and by email through Epic 11 (no longer email only).
- Permission `subscriptions.gift`. Audit entry for the gift. No Admin cancel.
