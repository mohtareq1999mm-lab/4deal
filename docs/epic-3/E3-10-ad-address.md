# E3-10 Ad address

ClickUp: [E3-10 Ad address](https://app.clickup.com/t/123nktk117z) (pulled 2026-12-08). Priority: P1. Teams: BE, FE. Sprint: sprint-4. Decision status: Confirmed. Stage: S6. Decisions: D35, D36.

User story: As a visitor, I want readable ad links, so that I can share them.

## Acceptance criteria (word for word)

1. Each ad has a readable address built from a slug.
2. The address is /ads/{number}-{title}, for example /ads/123-شقة-للايجار. The number keeps it unique, and an old address after a title change redirects to the correct one.

## Criteria as decided 2026-12-14

- The slug is built from the approved title, Arabic letters kept, cut to 80 characters. No slug history: the number alone finds the ad, and the API returns the canonical `path`; the frontend redirects when the address differs.
- A replaced ad gets a new number; the old address answers 404 once the old ad is deleted.

## Design

- `AdSlug::for(string $title)` with `Str::slug($title, '-', null)` (to be checked in S6 for Arabic), cut to 80 characters on a word edge.
- Route parameter `{ad}` matches `\d+(-.*)?`; the number is taken and the rest ignored.

## Endpoints

| Method and path | Guard | Result |
|---|---|---|
| `GET /api/v1/ads/{ad}` | none | `{id, path: "/ads/123-شقة-للايجار", ...}` |

## Frontend contract

The ad page route is `/ads/[ref]`; when `path` from the API differs from the current address, redirect (301 on the server side) to `path`.

## UI notes

None beyond the redirect; share buttons use `path`.

## Error codes

None new. 404 for an unknown number or a non-public ad.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E3-10-01 | 1 | Unit | `test_TC_E3_10_01_slug_keeps_arabic_letters` |
| TC-E3-10-02 | 2 | Feature | `test_TC_E3_10_02_ad_is_found_by_number_with_any_slug` |
| TC-E3-10-03 | 2 | Feature | `test_TC_E3_10_03_path_follows_the_approved_title_after_an_edit` |
| TC-E3-10-04 | 1 | Unit | `test_TC_E3_10_04_slug_is_cut_to_80_characters` |
| TC-E3-10-05 | 2 | manual | Old address redirects to the new one in the frontend |

## Subtasks

| Id | ClickUp | Work |
|---|---|---|
| E3-10-BE | [123nktk11ce](https://app.clickup.com/t/123nktk11ce) | Slug generation with ad number, redirect from old addresses |
| E3-10-FE | [123nktk11cf](https://app.clickup.com/t/123nktk11cf) | Ad routes by slug |
| E3-10-TEST | [123nktk11cg](https://app.clickup.com/t/123nktk11cg) | Title change keeps the old link working; Arabic titles produce valid links |

## Changed by Epic 8 (2026-12-20)

The ad response gains `seo {title, description}` (Epic 8 D14). The slug rule (D35) is unchanged.
