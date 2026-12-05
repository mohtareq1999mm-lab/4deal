# E1-09 Email sending setup

ClickUp: https://app.clickup.com/t/123nktk12qh. Stage: S6. Ticket: #6 (mail failover config is in S4).

User story: As the team, we want reliable email sending, so that codes and notifications reach users on time.

## Acceptance criteria (word for word)

1. Resend is the main email provider and Google (SMTP) is the fallback. If Resend fails, sending switches to Google automatically. SPF, DKIM and DMARC are configured for the sending domain for both providers.
2. Before launch the team checks the daily sending limits of the Resend plan and of the Google account used as fallback.
3. Emails go through the queue with automatic retries. A failed email is recorded and raises an alert.
4. Code emails (registration, recovery, Admin sign-in) have priority over other emails.
5. Email templates exist in Arabic and English (Admin emails in Arabic only), laid out right to left in Arabic, and follow the language rule in E1-07.
6. The sender name and address are fixed, and the support address is a setting (E1-06).
7. Before launch, delivery is checked on real mailboxes (Gmail, Outlook, Yahoo), including the Spam folder.

## Design

`failover` mailer: resend, then smtp. Sender from `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` (default "4Deal"). Mailables are queued; code emails on `high`, others on `default`. DNS records in `docs/epic-1/email-dns.md`. Open: retry count and backoff, final sender address (PLAN.md).

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E1-09-01 | 1 | Integration | `test_TC_E1_09_01_failover_sends_through_second_mailer_when_first_fails` |
| TC-E1-09-02 | 1 | manual | SPF, DKIM, DMARC pass for both providers |
| TC-E1-09-03 | 2 | manual | Daily limits of Resend and Google checked and recorded |
| TC-E1-09-04 | 3 | Integration | `test_TC_E1_09_04_mail_is_queued_with_retries_and_failure_alerts` |
| TC-E1-09-05 | 4 | Unit | `test_TC_E1_09_05_code_mail_uses_high_queue` |
| TC-E1-09-06 | 5 | Feature | `test_TC_E1_09_06_mail_language_and_admin_arabic_only` |
| TC-E1-09-07 | 6 | Unit | `test_TC_E1_09_07_sender_comes_from_env` |
| TC-E1-09-08 | 7 | manual | Delivery to Gmail, Outlook and Yahoo, including Spam |
