# 0006 Response envelope and error codes

Status: accepted

## Decision
- Success: `{success: true, data, meta?, message?, request_id}`. Pagination uses `page` and `per_page` (maximum 100). Nothing to return: HTTP 200 with `data: null` and a `message` translated from the `Accept-Language` header (no 204, so the frontend always gets a message).
- Error: `{success: false, code, message, errors, meta?, request_id}`. `code` comes from one `ErrorCode` enum and never changes. `meta.retry_after` gives seconds.
- The server always makes the request id and ignores any incoming `X-Request-Id`.
- Language: `Accept-Language` (`ar` or `en`; anything else becomes `ar`).
- Dates are UTC ISO 8601; date filters take Cairo calendar dates.

## Consequences
The frontend parses one format and uses stable codes with translated messages.

## Rejected
Plain Resource JSON; Laravel's default error shape; keeping a client request id.
