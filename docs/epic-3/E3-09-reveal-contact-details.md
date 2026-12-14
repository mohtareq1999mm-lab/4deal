# E3-09 Reveal contact details

ClickUp: [E3-09 Reveal contact details](https://app.clickup.com/t/123nktk117y) (pulled 2026-12-08). Priority: P0. Teams: BE, FE, UI. Sprint: sprint-4. Decision status: Confirmed. Stage: S6. Decisions: D33, D34, D36.

User story: As a visitor, I want to see an advertiser's contact details after I log in, so that I can reach them.

## Acceptance criteria (word for word)

1. Visitors browse all ads without an account.
2. Contact details show only after login, and the user returns to the same ad after logging in.
3. Contact details are not in the page or in the API response for logged-out visitors.
4. Pressing "show number" and pressing WhatsApp or call are recorded as separate events.

## Criteria as decided 2026-12-14

- Criterion 1: `GET /api/v1/ads/{ad}` needs no account and returns only public ads (live and not past `expires_at`).
- Criterion 2: the frontend sends the user to sign-in and back to the ad (Epic 1 return URL); numbers come only from the contact endpoint for signed-in users.
- Criterion 3: the public ad response carries only `has_phone` and `has_whatsapp`; never a number. Hidden numbers are never returned, also to signed-in users.
- Criterion 4: `reveal`, `whatsapp` and `call` events in `ad_contact_events` (ad, user, type, time). Both endpoints are throttled per user.

## Endpoints

| Method and path | Guard | Body | Result |
|---|---|---|---|
| `GET /api/v1/ads/{ad}` | none | | The public ad (E3-10) |
| `POST /api/v1/ads/{ad}/contact` | `api` | | `{phone, whatsapp}` (shown numbers only, else null); records `reveal` |
| `POST /api/v1/ads/{ad}/contact-events` | `api` | `type` (`whatsapp` or `call`) | 200 message; records the event |

## Frontend contract

Public: `"contact": {"has_phone": true, "has_whatsapp": false}`. Signed-in reveal: `{"phone": "+201001234567", "whatsapp": null}`.

## UI notes

Contact box on the ad page: "Show number" button (signed-out users go to sign-in and return to the ad), then the number with Call and WhatsApp buttons that record their event before opening the app.

## Error codes

Reused: 401 `auth.unauthenticated`, 404 for a non-public ad, 429 throttle.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-09-01 | 1 | Feature | `test_TC_E3_09_01_guests_read_public_ads` |
| TC-E3-09-02 | 3 | Feature | `test_TC_E3_09_02_public_ad_response_has_no_contact_numbers` |
| TC-E3-09-03 | 2 | Feature | `test_TC_E3_09_03_contact_endpoint_needs_sign_in` |
| TC-E3-09-04 | 3 | Feature | `test_TC_E3_09_04_hidden_numbers_are_never_returned` |
| TC-E3-09-05 | 4 | Feature | `test_TC_E3_09_05_reveal_whatsapp_and_call_are_separate_events` |
| TC-E3-09-06 | 4 | Feature | `test_TC_E3_09_06_contact_endpoints_are_throttled_per_user` |
| TC-E3-09-07 | 1 | Feature | `test_TC_E3_09_07_non_public_ads_answer_404_to_contact` |
| TC-E3-09-08 | 2 | manual | Sign-in returns the user to the same ad |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-09-BE | [123nktk11ca](https://app.clickup.com/t/123nktk11ca) | Contact endpoint for logged-in users only; reveal and click events |
| E3-09-FE | [123nktk11cb](https://app.clickup.com/t/123nktk11cb) | Login then return to the same ad; reveal, WhatsApp and call buttons |
| E3-09-UI | [123nktk11cc](https://app.clickup.com/t/123nktk11cc) | Contact box design |
| E3-09-TEST | [123nktk11cd](https://app.clickup.com/t/123nktk11cd) | Contact absent from page and API for logged-out visitors (security); events recorded |
