# Epic 1: Foundation

Source: ClickUp, space 4Deal, folder EP-1, list "Sprint 1 (11/29 - 12/5)". Exported 2026-12-02. 62 tasks, all status Open.

Plan: `PLAN.md`. Build runbook for agents: `IMPLEMENTATION.md`. Story sprint tags re-checked against ClickUp on 2026-12-03 (no change).

## Stage to story map

| Stage | Story |
|---|---|
| S0 to S3, S5 | Setup (plan, specs, dependencies, MySQL tests, module skeletons) |
| S4 | E1-13, E1-08, E1-07 (BE) |
| S5a | E1-05 (audit core) |
| S5b | E1-06 (settings core, legal documents) |
| S6 | E1-09 |
| S7 | E1-04 |
| S8 | E1-12, E1-03 (Admin sign-in) |
| S9 | E1-01 |
| S10 | E1-03 (User) |
| S11 | E1-05 |
| S12 | E1-06 |
| S13 | E1-02 |
| S14 | E1-10 |
| S15 | E1-11, E1-01 (release mobile) |
| S16 | Epic close |

Epic task: [Epic 1: Foundation](https://app.clickup.com/t/123nktk116w), priority high, tags `epic-1`, `wave-1`.

Each story (E1-nn) is assigned to Karim Naser, Eyad Osama, Mohamed Tareq and Esraa Mohamed. Its sub-tasks (BE, FE, UI, TEST) have no assignee yet. Sprint comes from the `sprint-1` and `sprint-2` tags. ClickUp shortens long titles with "...".


## [E1-01 Register and verify an account](https://app.clickup.com/t/123nktk1177)

Spec: [E1-01-register-and-verify.md](E1-01-register-and-verify.md)

Priority: high. Sprint: 1. Build stages: S9, S15.
Updated 2026-12-03, see ClickUp: Arabic-digit rule and mobile release behaviour clarified.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-01-BE Registration endpoint; email and mobile cleaning and validation with database unique ...](https://app.clickup.com/t/123nktk119n) | high | 1 |
| [E1-01-FE Registration form (fixed +20 prefix, English-digit hint, show/hide password, one Terms ...](https://app.clickup.com/t/123nktk119p) | high | 1 |
| [E1-01-UI Registration and code screens in Arabic and English](https://app.clickup.com/t/123nktk119q) | high | 1 |
| [E1-01-TEST Valid, wrong, expired and repeated codes; old code after resend; code burned after 3 ...](https://app.clickup.com/t/123nktk119r) | high | 1 |

## [E1-02 Sign in with Google](https://app.clickup.com/t/123nktk1178)

Spec: [E1-02-sign-in-with-google.md](E1-02-sign-in-with-google.md)

Priority: normal. Sprint: 2.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-02-BE Google sign-in with server-side token check; identify by Google user id; link by verified ...](https://app.clickup.com/t/123nktk119t) | normal | 2 |
| [E1-02-FE Google button with the Terms notice; in-app browser detection and hint; mobile number ...](https://app.clickup.com/t/123nktk119u) | normal | 2 |
| [E1-02-UI Sign-in screens, in-app browser hint, "Google account" message](https://app.clickup.com/t/123nktk119v) | normal | 2 |
| [E1-02-TEST New Google user; existing verified email; existing pending account; cancelled sign-in ...](https://app.clickup.com/t/123nktk119w) | normal | 2 |

## [E1-03 Sign in, sign out and recover a password](https://app.clickup.com/t/123nktk1179)

Spec: [E1-03-sign-in-sign-out-recovery.md](E1-03-sign-in-sign-out-recovery.md)

Priority: high. Sprint: 1. Build stages: S8 (Admin), S10 (User).
Updated 2026-12-03, see ClickUp: refresh token grace window (20 seconds) added.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-03-BE Sign-in by mobile or email; attempt limits (account and IP, Admin stricter); sessions ...](https://app.clickup.com/t/123nktk119x) | high | 1 |
| [E1-03-FE Sign-in screen (mobile or email); recovery screens; Admin sign-in with code and ...](https://app.clickup.com/t/123nktk119y) | high | 1 |
| [E1-03-UI Screens in both languages (Admin screens in Arabic only)](https://app.clickup.com/t/123nktk119z) | high | 1 |
| [E1-03-TEST Wrong password limits; sign-in by mobile and by email; wrong, expired and reused codes ...](https://app.clickup.com/t/123nktk11a0) | high | 1 |

## [E1-04 Roles and permissions](https://app.clickup.com/t/123nktk117a)

Spec: [E1-04-roles-and-permissions.md](E1-04-roles-and-permissions.md)

Priority: high. Sprint: 1.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-04-BE Permission registry (resource.action); roles; several roles per user; permission check on ...](https://app.clickup.com/t/123nktk11a1) | high | 1 |
| [E1-04-FE Roles and permissions screens (Arabic only); hide what is not allowed](https://app.clickup.com/t/123nktk11a2) | high | 1 |
| [E1-04-UI Roles screens](https://app.clickup.com/t/123nktk11a3) | high | 1 |
| [E1-04-TEST A user without permission is refused by the API, not only hidden (second BE); CI ...](https://app.clickup.com/t/123nktk11a4) | high | 1 |

## [E1-05 Audit log](https://app.clickup.com/t/123nktk117b)

Spec: [E1-05-audit-log.md](E1-05-audit-log.md)

Priority: high. Sprint: 2. Build stages: S5a, S11.
Updated 2026-12-03, see ClickUp: database enforcement replaced by application-only protection.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-05-BE Audit mechanism written in the same transaction as the action; entry fields; masking ...](https://app.clickup.com/t/123nktk11a5) | high | 2 |
| [E1-05-FE Audit log screen with filters and a readable old/new view](https://app.clickup.com/t/123nktk11a6) | high | 2 |
| [E1-05-UI Audit log screen](https://app.clickup.com/t/123nktk11a7) | high | 2 |
| [E1-05-TEST Each action that exists leaves one entry; failed or rolled-back action leaves none ...](https://app.clickup.com/t/123nktk11a8) | high | 2 |

## [E1-06 Admin settings](https://app.clickup.com/t/123nktk117c)

Spec: [E1-06-admin-settings.md](E1-06-admin-settings.md)

Priority: high. Sprint: 2.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-06-BE Settings registry with defaults and limits; audited changes; payment method permission ...](https://app.clickup.com/t/123nktk11a9) | high | 2 |
| [E1-06-FE Settings screen (Arabic only); Terms and Privacy editing screens with draft and Publish ...](https://app.clickup.com/t/123nktk11aa) | high | 2 |
| [E1-06-UI Settings screen and Terms/Privacy editing screens](https://app.clickup.com/t/123nktk11ab) | high | 2 |
| [E1-06-TEST A changed value changes behavior without a new release (web, queue and jobs); values ...](https://app.clickup.com/t/123nktk11ac) | high | 2 |

## [E1-07 Arabic and English with RTL and LTR](https://app.clickup.com/t/123nktk117d)

Spec: [E1-07-arabic-and-english.md](E1-07-arabic-and-english.md)

Priority: high. Sprint: 1.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-07-BE Translatable content with Arabic fallback and Arabic-required validation; user language ...](https://app.clickup.com/t/123nktk11ad) | high | 1 |
| [E1-07-FE Language switch; language in the link; direction by language; English digits and ...](https://app.clickup.com/t/123nktk11ae) | high | 1 |
| [E1-07-UI RTL and LTR design rules and components (Sprint 1); Arabic-first screens; style guide and ...](https://app.clickup.com/t/123nktk11af) | high | 1 |
| [E1-07-TEST Key screens in both languages; missing English falls back to Arabic; missing UI text ...](https://app.clickup.com/t/123nktk11ag) | high | 1 |

## [E1-08 Time handling](https://app.clickup.com/t/123nktk117e)

Spec: [E1-08-time-handling.md](E1-08-time-handling.md)

Priority: high. Sprint: 1.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-08-BE UTC storage; Africa/Cairo from one setting; expiry at end of the Cairo day; jobs that run ...](https://app.clickup.com/t/123nktk11ah) | high | not tagged |
| [E1-08-FE Show times in Africa/Cairo, with the zone set explicitly on server and browser](https://app.clickup.com/t/123nktk11aj) | high | 2 |
| [E1-08-TEST Expiry near midnight; item hidden when a job is late; monthly cycle on the 31st; one ...](https://app.clickup.com/t/123nktk11ak) | high | 2 |

## [E1-09 Email sending setup](https://app.clickup.com/t/123nktk12qh)

Spec: [E1-09-email-sending.md](E1-09-email-sending.md)

Priority: high. Sprint: 1.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-09-BE Resend as main provider and Google as automatic fallback; domain records for both; queue ...](https://app.clickup.com/t/123nktk12qp) | high | 1 |
| [E1-09-UI Email templates in Arabic and English](https://app.clickup.com/t/123nktk12qq) | high | 1 |
| [E1-09-TEST Delivery to real mailboxes from both providers (including Spam); main provider failure ...](https://app.clickup.com/t/123nktk12qr) | high | 1 |

## [E1-10 User account details](https://app.clickup.com/t/123nktk12qj)

Spec: [E1-10-user-account-details.md](E1-10-user-account-details.md)

Priority: normal. Sprint: 2.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-10-BE Change password, email and mobile with the code service; session revocation; notices ...](https://app.clickup.com/t/123nktk12qt) | normal | 2 |
| [E1-10-FE Account details screens](https://app.clickup.com/t/123nktk12qu) | normal | 2 |
| [E1-10-UI Account details screens in Arabic and English](https://app.clickup.com/t/123nktk12qv) | normal | 2 |
| [E1-10-TEST Change email with wrong and expired codes; new email already taken; password change ...](https://app.clickup.com/t/123nktk12qw) | normal | 2 |

## [E1-11 Suspend and reactivate an account](https://app.clickup.com/t/123nktk12qk)

Spec: [E1-11-suspend-and-reactivate.md](E1-11-suspend-and-reactivate.md)

Priority: high. Sprint: 2. Build stage: S15.
Updated 2026-12-03, see ClickUp: simple users list added.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-11-BE Suspend and reactivate actions with a required reason; revoke sessions; audit entries](https://app.clickup.com/t/123nktk12qx) | high | 2 |
| [E1-11-FE Suspend and reactivate in the users screen (Arabic only)](https://app.clickup.com/t/123nktk12qy) | high | 2 |
| [E1-11-UI Users screen actions and the suspension reason form](https://app.clickup.com/t/123nktk12qz) | high | 2 |
| [E1-11-TEST Suspended user refused within 1 minute; message after correct password; reactivation ...](https://app.clickup.com/t/123nktk12r0) | high | 2 |

## [E1-12 First Admin and Admin accounts](https://app.clickup.com/t/123nktk12qm)

Spec: [E1-12-first-admin-and-admin-accounts.md](E1-12-first-admin-and-admin-accounts.md)

Priority: high. Sprint: 1. Build stage: S8.
Updated 2026-12-03, see ClickUp: invitation code validity and Admin list clarified.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-12-BE First Super Admin from .env; invitation flow; deactivation; backup code regeneration ...](https://app.clickup.com/t/123nktk12r1) | high | 1 |
| [E1-12-FE Invitation and Admin list screens (Arabic only); first sign-in password change](https://app.clickup.com/t/123nktk12r2) | high | 1 |
| [E1-12-UI Admin accounts screens](https://app.clickup.com/t/123nktk12r3) | high | 1 |
| [E1-12-TEST First sign-in forces a new password; invitation code rules; last Super Admin protected ...](https://app.clickup.com/t/123nktk12r4) | high | 1 |

## [E1-13 Scheduler and queue foundation](https://app.clickup.com/t/123nktk12qn)

Spec: [E1-13-scheduler-and-queue.md](E1-13-scheduler-and-queue.md)

Priority: high. Sprint: 1. Build stage: S4.
Updated 2026-12-03, see ClickUp: two always-running workers and failed-job alert rules added.

| Sub-task | Priority | Sprint |
|---|---|---|
| [E1-13-BE Scheduler setup; queue with fallback; failed-job record and alert; job rules (no overlap ...](https://app.clickup.com/t/123nktk12r5) | high | 1 |
| [E1-13-TEST Same job run twice changes nothing; failed job raises an alert; queue fallback works](https://app.clickup.com/t/123nktk12r6) | high | 1 |
