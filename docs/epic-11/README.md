# Epic 11: Notifications foundation

ClickUp: [Epic 11: Notifications foundation](https://app.clickup.com/t/123nktk2w0e). Created in the Epic 4 grilling on 2026-12-15 (Epic 4 PLAN.md D7, D17). Wave 3, built **before Epic 4**; Epic 4 depends on it. Teams: BE, FE, UI.

Takes over two stories from [Epic 10: Analytics and notifications](https://app.clickup.com/t/123nktk1175): [E10-04 Notifications](https://app.clickup.com/t/123nktk119b) and [E10-05 Reminder schedule](https://app.clickup.com/t/123nktk119c). Epic 10 keeps analytics only (E10-01 to E10-03); E10-04 and E10-05 are archived in ClickUp with a pointer here. Named Epic 11 so Epics 4 to 10 keep their numbers, task ids and test-case ids.

Users are told when something changes, in the app and by email, in their language, without checking by hand.

## Stories

| Id | Story | Replaces | File |
|---|---|---|---|
| [E11-01](https://app.clickup.com/t/123nktk2w0h) | Notification store and API | E10-04 (in-app part) | [N1-notification-store.md](N1-notification-store.md) |
| [E11-02](https://app.clickup.com/t/123nktk2w0j) | One dispatch path from domain events | E10-04 (events) | [N2-dispatch-from-events.md](N2-dispatch-from-events.md) |
| [E11-03](https://app.clickup.com/t/123nktk2w0k) | Email layout redesign | E10-04-UI (email part) | [N3-email-layout.md](N3-email-layout.md) |
| [E11-04](https://app.clickup.com/t/123nktk2w0m) | Reminder schedule | E10-05 | [N4-reminder-schedule.md](N4-reminder-schedule.md) |

## GitHub

Spec #54. Tickets: #55 store and API (N1), #56 email layout (N3), #57 notifications from events (N2), #58 reminders (N4), #59 epic close.

## Decisions

- Laravel database notifications (built into the framework): no new dependency.
- Every notified action goes through its domain event, after commit, to one notification class that sends in-app and email. The direct `Mail::to` calls in Ads move to this path.
- Account and security mails stay email only and are not in-app: one-time codes, password changed, email changed, mobile number released, Admin invitation, payment methods changed (to Super Admins).
- Payment notifications from E10-04 (payment confirmed with the invoice, payment rejected) ship with Epic 5 on this foundation (`docs/epic-5`, tickets #76 and #78). Epic 5 also adds Admin in-app notifications on this store (#75).

## Effort

Backend about 4 to 5 days, front end about 2 to 3 days (notification list, unread badge), UI about 2 to 3 days (notification and email design). Epic 4 starts about one week later; Epic 10 shrinks by about 2 to 3 days.
