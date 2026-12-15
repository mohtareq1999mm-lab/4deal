# N2 One dispatch path from domain events

User story: As a user, I want to be told about every change to my ads and subscriptions, in the app and by email, in my language.

## Criteria

1. One notification class per event sends in-app and email, queued after commit, in the user's language (Arabic or English).
2. Epic 3 events that notify: ad approved; ad rejected; revision approved (edit, replace, correction); revision rejected (a third rejected correction says the suspension is now final); ad suspended; ad reinstated; ad moved; batch move summary; ad expired (new, no mail today).
3. Epic 4 events (built in Epic 4 on this path): gift received; subscription started; package ending in 7 days and in 1 day; subscription ended with ads stopped; grace reminder; ads deleted after grace; ads returned with places left; choice needed and its warnings; choice applied automatically; paid ad rejected.
4. The six direct `Mail::to` calls in `modules/Ads` are replaced by this path. Account and security mails stay email only.

Teams: BE. Old ids: E10-04-BE, E10-04-TEST ("each event sends the right message in the right language").
