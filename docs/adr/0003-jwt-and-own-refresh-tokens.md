# 0003 JWT access tokens, own refresh tokens, per-request status check

Status: accepted

## Context
The PO asked for JWT with a revocable refresh token. A suspended account must fail within 1 minute.

## Decision
- Access tokens are JWT from `php-open-source-saver/jwt-auth`, valid 15 minutes.
- Refresh tokens are our own, hashed and rotated, in a `refresh_tokens` table. The previous token still works for 20 seconds after replacement; reuse after that revokes the whole family.
- A token is valid only if its `iat` is at least the account's `tokens_valid_after`, compared in whole seconds.
- Account status is cached for at most 60 seconds; suspend and deactivate clear the cache at once.

## Consequences
- One session can be revoked without touching the others.
- Signing out everywhere and signing in again in the same second still works.

## Rejected
Laravel Sanctum; the package's own refresh; 1-minute tokens; blacklisting every token.
