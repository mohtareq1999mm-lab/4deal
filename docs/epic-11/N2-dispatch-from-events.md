# N2 One dispatch path from domain events

User story: As a user, I want to be told about every change to my ads and subscriptions, in the app and by email, in my language.

## Criteria

1. One notification class per event sends in-app and email, queued after commit, in the user's language (Arabic or English).
2. Epic 3 events that notify: ad approved; ad rejected; revision approved (edit, replace, correction); revision rejected (a third rejected correction says the suspension is now final); ad suspended; ad reinstated; ad moved; batch move summary; ad expired (new, no mail today).
3. Epic 4 events (built in Epic 4 on this path): gift received; subscription started; package ending in 7 days and in 1 day; subscription ended with ads stopped; grace reminder; ads deleted after grace; ads returned with places left; choice needed and its warnings; choice applied automatically; paid ad rejected.
4. The six direct `Mail::to` calls in `modules/Ads` are replaced by this path. Account and security mails stay email only.

Teams: BE. Old ids: E10-04-BE, E10-04-TEST ("each event sends the right message in the right language").

## Test cases

Criterion numbers refer to the numbered criteria above. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E11-02-01 | 1 | Feature | `test_TC_E11_02_01_each_ad_event_sends_in_app_and_email_in_the_owner_locale` |
| TC-E11-02-02 | 1 | Integration | `test_TC_E11_02_02_rolled_back_change_sends_nothing` |
| TC-E11-02-03 | 2 | Feature | `test_TC_E11_02_03_third_rejected_correction_says_the_suspension_is_final` |
| TC-E11-02-04 | 2 | Feature | `test_TC_E11_02_04_batch_move_sends_one_summary_per_owner` |
| TC-E11-02-05 | 2 | Feature | `test_TC_E11_02_05_ad_expired_notifies_the_owner` |
| TC-E11-02-06 | 4 | Unit | `test_TC_E11_02_06_no_mail_to_call_left_in_the_ads_module` |
| TC-E11-02-07 | 4 | Feature | `test_TC_E11_02_07_account_and_security_mails_stay_email_only` |
