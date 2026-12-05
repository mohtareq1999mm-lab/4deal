# 0008 Queue and cache failover

Status: accepted (D2, D3)

## Decision
- Queue: Laravel's `failover` connection pushes to Redis, then to the database. Two Supervisor workers run all the time, one per connection, both on `high,default`. Code emails go on `high`. Jobs are safe to run twice and do not overlap.
- Cache: a `failover` store (Redis, then database) serves the cache, rate limiter, locks, settings and account status.
- Mail: Resend, then Google SMTP.

## Consequences
If Redis is down the API keeps working, slower. A job pushed to the database during an outage is still processed.

## Rejected
A health check that starts a database worker on demand; Redis only.
