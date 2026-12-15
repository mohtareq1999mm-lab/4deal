# N1 Notification store and API

User story: As a user, I want to see my notifications in the app, so that I know what changed.

## Criteria

1. Every notification is stored for its user with its type, its data and whether it was read.
2. `GET /api/v1/me/notifications` lists them, newest first, paged. `GET /api/v1/me/notifications/unread-count` returns the unread count.
3. The user marks one notification read, or all of them.
4. A user never sees another user's notifications.

Teams: BE (store, API), FE (notification list, unread badge), UI (design). Old ids: E10-04-BE, E10-04-FE.
