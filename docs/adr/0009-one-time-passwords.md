# 0009 One-time passwords with spatie/laravel-one-time-passwords

Status: accepted (ticket #24; dependency approved 2026-12-05)

## Decision
All five code purposes (registration, password_recovery, admin_sign_in, email_change, admin_invitation) store their codes through `spatie/laravel-one-time-passwords` v1. `Identity/Services/OneTimeCodeService` is the one entry point (`issue`, `verify`); it uses `OneTimePasswordRepository` and the package model. `User` and `Admin` use the package trait `HasOneTimePasswords`, so a code belongs to the account that will use it (morph owner). Our own `verification_codes` table, `VerificationCode` model, `VerificationCodeRepository` and the Issue/Verify/RegistrationCodes Actions are removed.

## Rules mapped to the package
| Rule | Where |
|---|---|
| 6 digits | Package: `NumericOneTimePasswordGenerator` (`password_length` 6). |
| Valid 10 minutes | Package: `expires_at`, `isExpired()`; value from `identity.codes.ttl_minutes`. |
| Table, owner, expired-row pruning | Package: `one_time_passwords` table, morph owner, `MassPrunable` (`model:prune`, scheduled daily). |
| Single use | Package model; row is deleted on success. |
| New code cancels the old one | Package option `only_one_active_one_time_password_per_user` is per account, not per purpose, so it is off; the repository deletes the owner's codes of the same purpose. |
| Purpose binding | Custom: `purpose` column (the package has none). |
| 3 wrong attempts burn the code | Custom: `attempts` column. The package only rate-limits tries per user (5 per minute) and never burns a code. |
| Not stored in plain text | Custom: `password` holds an HMAC (app key). The package stores and compares the plain code. |
| 60 s between sends, 3 per hour per email, `meta.retry_after` | Custom: Laravel `RateLimiter` in `OneTimeCodeService::issue`. The package has no send limit. |
| Admin sign-in challenge id | Custom: `challenge_id` column. |
| Email change to a new address | Custom: `email` column holds the new address; the owner is the signed-in user. |
| Password recovery for an unknown email | Custom: no owner, so no row is stored; the send limits still apply and the answer is the same. |

The package actions `ConsumeOneTimePasswordAction`, its same-origin check, its Livewire component and its notification are not used (origin enforcement is off). Their error results do not match our error codes (`auth.code_invalid`, `auth.code_expired`, `auth.code_burned`), so `verify` is ours. Package migrations are not published: the module migration `2026_12_07_100000_...` creates `one_time_passwords` with the extra columns.

## Cut-over
The migration creates `one_time_passwords` and drops `verification_codes` (only the Identity code service used it). Open codes are not copied. Codes live 10 minutes, so a user who is mid-flow at deploy time asks for a new code. `down()` recreates the old table, empty.

## Consequences
A consumed code is deleted, so it leaves no "used" row (one test now checks that no row is left). A new send of the same purpose replaces the open one for that account.

## Rejected
Using the package consume action as is (no purpose, no burn, plain text, other error model). Writing a package-free service (the ticket asks for the package).
