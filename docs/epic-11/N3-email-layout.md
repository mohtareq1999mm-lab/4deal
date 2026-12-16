# N3 Email layout redesign

User story: As a user, I want emails that look professional and read well in my language.

## Criteria

1. One shared `emails.layout`: header with the brand, body, one main button, footer; right-to-left for Arabic, left-to-right for English.
2. All existing mails use it: Identity (verification code, password changed, account notice), Admin (invitation; Admin sign-in and password mails reuse the Identity mails), Settings (payment methods changed), Ads (approved, rejected, moved, move summary, suspended, reinstated), and every new notification mail.
3. The layout renders correctly in the main mail clients (manual check).

Teams: UI (design), BE (layout and moving the mails). Old id: E10-04-UI (email part).

## Test cases

Criterion numbers refer to the numbered criteria above. Write each test before its code.

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E11-03-01 | 1 | Feature | `test_TC_E11_03_01_arabic_mail_renders_rtl_through_the_shared_layout` |
| TC-E11-03-02 | 1 | Feature | `test_TC_E11_03_02_english_mail_renders_ltr_through_the_shared_layout` |
| TC-E11-03-03 | 2 | Feature | `test_TC_E11_03_03_every_mailable_uses_the_shared_layout` |
