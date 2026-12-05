# 0005 MySQL for tests

Status: accepted

## Context
Production uses MySQL 8. Unique indexes, JSON columns and locking differ between engines.

## Decision
All suites run on MySQL 8, locally (`4deal_testing`) and in CI (a `mysql:8` service).

## Consequences
Tests match production behaviour. Developers need a local MySQL.

## Rejected
SQLite in memory; PostgreSQL.
