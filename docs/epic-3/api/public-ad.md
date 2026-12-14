# Public ad, address and contact API (Epic 3, ticket #46)

Scramble lists every endpoint at `/docs/api.json` with its `@errors`.

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/ads/{ad}` | none | The public ad |
| `POST /api/v1/ads/{ad}/contact` | user | `{phone, whatsapp}` (shown numbers, else `null`); records `reveal` |
| `POST /api/v1/ads/{ad}/contact-events` | user | 200 message; body `type` is `whatsapp` or `call`; records the event |

## Address (D35)

`{ad}` is `{id}` or `{id}-{anything}`; only the number is used. The response carries the canonical `path`, `/ads/{id}-{slug}`, built from the current (approved) title by `AdSlug`: `Str::slug($title, '-', null)` keeps Arabic letters (checked by TC-E3-10-01), cut to 80 characters on a word edge. A title with no letters or digits gives `/ads/{id}`. No slug history: the frontend redirects when `path` differs from the address.

## Public ad (D34, D36)

Only a `live` ad with `expires_at` in the future is public. Pending, paused, rejected, expired, suspended and deleted ads answer 404 (`http.not_found`) on all three endpoints.

Fields: `id`, `path`, `title`, `description`, `price`, `category {id, name}` (the real name, also for a hidden category), `area`, `contact {has_phone, has_whatsapp}`, `values`, `gallery`, `media`, `published_at`, `expires_at`. Numbers are never in this response. `has_phone` is true when a phone exists and `show_phone` is on; the same for WhatsApp.

## Contact (D34)

Hidden numbers are never returned, also to the signed-in user. Events go to `ad_contact_events` (ad, user, type, time) with type `reveal`, `whatsapp` or `call`. Both POST endpoints share one limit, 30 requests a minute per user (429 `http.too_many_requests`). Errors: 401 `auth.unauthenticated`, 404 `http.not_found`, 422 `validation.failed` (bad `type`).

Tests: TC-E3-09-01 to 07, TC-E3-10-01 to 04, TC-E2-01-32 (`PublicAdTest`, `AdContactTest`, `AdSlugTest`). TC-E3-09-08 and TC-E3-10-05 are manual (frontend).
