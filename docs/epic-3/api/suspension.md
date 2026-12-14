# Suspension API (Epic 3, ticket #49)

Admin routes (Admin bearer token) need the permission `ads.suspend`. Responses use the standard envelope. Scramble lists every endpoint at `/docs/api.json` with its `@errors`.

| Method and path | Body | Result |
|---|---|---|
| `POST /api/v1/admin/ads/{ad}/suspend` | `reason` (required, up to 1000), `mode` (`correction` or `final`) | The ad (Admin detail shape) |
| `POST /api/v1/admin/ads/{ad}/reinstate` | | The ad |
| `PUT /api/v1/me/ads/{ad}` | the edit body | Owner: sends a correction when the ad is suspended with `correction` |

## Suspend

Only a `live` or `paused` ad can be suspended (other states give 409 `ads.invalid_state`). The ad's status is kept in `status_before_suspension`, `correction_count` starts at 0 and the open revision is cancelled (its files fall under the 7-day cleanup). The clock keeps running and the slot is not returned. The owner gets a queued email with the reason and the mode, the action is audited as `ad.suspended` (with the reason) and `AdSuspended` fires after commit.

The owner ad shows:

```json
{"status": "suspended", "suspension": {"mode": "correction", "reason": "...", "corrections_left": 2}}
```

`corrections_left` is 0 for `final`.

## Corrections

With `mode` `correction` the owner sends the corrected ad with `PUT /api/v1/me/ads/{ad}`. It becomes one open revision of type `correction` in the review queue (`type=correction` filter); it uses no slot. A new correction supersedes the open one.

- Approve (`ads.review`): the content is applied and the ad returns to its status before the suspension, or to `expired` when `expires_at` has passed. The suspension fields are cleared.
- Reject: `correction_count` goes up by one. The third rejection sets `mode` to `final`.
- With `mode` `final`, `PUT` and `POST /me/ads/{ad}/replace` answer 409 `ads.invalid_state`.

## Reinstate

Only a suspended ad can be reinstated (else 409 `ads.invalid_state`). It returns to the status before the suspension, or to `expired` when `expires_at` has passed. A waiting correction is cancelled. The slot is not returned and lost days are not compensated. Audited as `ad.reinstated`, the owner is emailed and `AdReinstated` fires after commit. Owners cannot reinstate: the route is Admin-only.

## Slot rule

A suspended ad holds its slot. A `final` suspension stops holding it one month after `published_at` (`BusinessTime::monthlyCycle`), and never while `free_allowance_renews_monthly` is off (`AllowanceService::holdsSlot`).

Errors: `validation.failed` (422), `ads.invalid_state` (409), `http.not_found` (404), `auth.unauthenticated` (401), `auth.forbidden` (403).
