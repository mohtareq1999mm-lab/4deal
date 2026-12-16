# N1 Notification store and API

User story: As a user, I want to see my notifications in the app, so that I know what changed.

## Criteria

1. Every notification is stored for its user with its type, its data and whether it was read.
2. `GET /api/v1/me/notifications` lists them, newest first, paged. `GET /api/v1/me/notifications/unread-count` returns the unread count.
3. The user marks one notification read, or all of them.
4. A user never sees another user's notifications.

Teams: BE (store, API), FE (notification list, unread badge), UI (design). Old ids: E10-04-BE, E10-04-FE.

## Test cases

Criterion numbers refer to the numbered criteria above. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E11-01-01 | 1 | Integration | `test_TC_E11_01_01_notification_is_stored_for_its_user_unread` |
| TC-E11-01-02 | 2 | Feature | `test_TC_E11_01_02_list_is_newest_first_and_paged` |
| TC-E11-01-03 | 2 | Feature | `test_TC_E11_01_03_unread_count_matches_unread_notifications` |
| TC-E11-01-04 | 3 | Feature | `test_TC_E11_01_04_mark_one_read_lowers_the_count_by_one` |
| TC-E11-01-05 | 3 | Feature | `test_TC_E11_01_05_mark_all_read_sets_the_count_to_zero` |
| TC-E11-01-06 | 4 | Feature | `test_TC_E11_01_06_another_users_notification_answers_404` |
