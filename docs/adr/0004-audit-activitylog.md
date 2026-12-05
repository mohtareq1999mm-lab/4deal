# 0004 Audit log with activitylog, application-only protection

Status: accepted (PO decision 2026-12-03)

## Context
E1-05 needs entries that cannot be edited or deleted.

## Decision
Use `spatie/laravel-activitylog`, extended with the actor snapshot, actor type, masked old and new values, reason, IP and device. Write each entry in the same transaction as the action. The log model throws on update and delete, and no route or action changes an entry. No MySQL triggers and no database privileges.

## Consequences
- Simple and testable.
- Accepted risk: a person with direct database access can still change entries, and backups are outside Release 1.

## Rejected
MySQL triggers; database privilege tricks; our own audit table.
