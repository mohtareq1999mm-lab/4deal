# 0002 Separate admins table and guard

Status: accepted

## Context
Admin rules differ from User rules: a 1-day session, an email code at sign-in, backup codes, no Google, invitations.

## Decision
Admins live in an `admins` table with their own `admin` guard and routes under `/api/v1/admin`. Roles belong to Admins only. A User token is refused on admin routes and the reverse (`lock_subject` stays on).

## Consequences
- No privilege mix-up between the two account types.
- Two sets of sign-in code, sharing the verification-code and token services.

## Rejected
One users table with a type column.
