# Epic 4: Implementation record and hand-over

Epic 4 (packages and subscriptions) is built on branch `epic-4` (spec #60, tickets #61 to #70). `PLAN.md` holds the decisions D1 to D31 and why. This file records what was built and what Epics 5, 7 and 8 must know. Epic 4 sits on top of Epic 11 (notifications): every mail below goes through its notification classes.

## What was built

| Ticket | Result |
|---|---|
| #61 | Module `modules/Subscriptions`. Table `packages`. Admin routes `GET/POST /admin/packages`, `PUT /admin/packages/{package}`, `POST .../stop-selling`, `POST .../put-on-sale` (permission `packages.manage`; no delete route). Public `GET /packages` (on sale only, by price then id). `ad_limits` is a list of `{ad_number, max_images_per_ad, max_videos_per_ad}`. |
| #62 | `categories.restricted`. `CategoryPostingRules::assertCanReceiveAd($categoryId, $unlockedCategoryIds)` refuses a restricted category (and its descendants) with 422 `catalog.category_not_postable` unless a subscription unlocks it. Runs on ad create, replacement submit and replacement approval. |
| #63 | Table `subscriptions` (copies every package value and right at grant). `SubscriptionService::grant(user, package, source, startsAt, endsAt)` is the only way to create one; sources `purchase` and `admin_gift`; states `approved`, `active`, `ended`. Gift in two steps: `POST /admin/users/{user}/subscription-gifts/preview` then `POST .../subscription-gifts` (permission `subscriptions.gift`). `GET /admin/users/{user}/subscriptions` (`subscriptions.view`). Owner dashboard `GET /me/subscriptions`. Notifications: gift received, subscription started. |
| #64 | Paid ads: `ads.subscription_id`, `ads.subscription_position` (unique pair), `ads.source = subscription`. Places taken under a row lock on the subscription (lowest free place). Free slots count only free ads. Approval sets `expires_at` to the subscription end and starts an approved purchase on its first publication. Media limits: ad number, then package, then category field, then settings. Error codes `subscriptions.no_ads_left`, `.not_started`, `.ended`, `ads.free_resubmit_not_allowed`. |
| #65 | `POST /me/ads/{ad}/move-to-subscription`. A free ad moves into a package and goes live at once; no way back to free. |
| #66 | `subscriptions:tick`, hourly in Africa/Cairo. Starts (day 8 for a purchase with no ad, the start date for a gift), reminders 7 and 1 day before the end, the end (ads become `expired` with `ads.stopped_at`), pending paid ads leave the review queue. |
| #67 | Grace period of 7 days, day-5 reminder, soft delete after day 7. Returns after any grant (event `SubscriptionGranted`, oldest first). `ads.needs_edit` for ads that fail the checks. Choice window of 2 days (`subscriptions.choice_ends_at`, `POST /me/subscriptions/{subscription}/choice`, 24 h and 6 h warnings, automatic pick). |
| #68 | Free resubmit of a rejected paid ad (`as_free: true` on `PUT /me/ads/{ad}`). A rejected paid ad otherwise resubmits into its own subscription. `free_resubmit` on the owner ad. Rejection text for a paid ad (D29). |
| #69 | `ads.show_on_home_page`, `PUT /me/ads/{ad}/home-page` with the per-subscription limit, error `subscriptions.no_home_page_left`. `rights {top_of_category, related_ads, home_page}` on the owner ad. Presigned uploads take `subscription_id` to check the media cap. |
| Review | Code review fixes in `888eb08` (see "Review" below). |

## Interfaces other epics use

- **Epic 5 (payments):** call `SubscriptionService::grant(user, package, SubscriptionSource::Purchase)` after a payment is confirmed. A purchase is `approved` with no dates; the tick or the first published ad starts it. Send the payment notifications through Epic 11. `TC-E4-07-06` ("a gift creates no payment request") is weak until a `payment_requests` table exists; make it assert that table then.
- **Epic 7 (home page, top of category, related ads):** read `ads.show_on_home_page` and the `rights` on the ad. This epic placed no ads on any page. Built in Epic 8 instead: `show_on_home_page` is the nomination the Admin places from (Epic 8 D8).
- **Epic 8 (Admin and reports):** `SubscriptionSource` and `SubscriptionStatus` enums; audit events `package.created`, `package.updated`, `package.stopped`, `package.put_on_sale`, `subscription.gifted`.

## Rules to keep

- Only `SubscriptionService` creates or starts a subscription. Starting always goes through `SubscriptionService::start`, which sends one started notification and sets `expires_at` on ads already placed.
- Null `ads.subscription_position` before any soft delete of a paid ad (the unique index counts soft-deleted rows).
- Lock order for a place: the subscription row first, then the ad.
- Every mail is a notification (event plus params, text built at read time) on `emails.layout`, and is listed in `EmailLayoutTest`.
- `ApiDocumentationTest` counts the `Ads`-tagged operations (26 now). Bump it when an Ads route is added.

## Review

The two-axis review of `902ed14...888eb08` found no layering, permission, raw SQL or direct-mail violations and all 82 `TC-E4-..` cases have a test. Fixed in `888eb08`: a paused ad moved into a purchase that had not started kept `expires_at = null` and would never expire (now set on start); mangled docblock, missing `@param` shape and missing `@errors`; duplicated free-place logic; hard-coded "2 days" and "7 days" in the grace texts; a named constant for the start offset. Skipped on purpose: DTOs for the gift methods, moving services between modules, merging the gift card text, routing the choice endpoint through `SubscriptionService`. Not done: the ad source `'subscription'` is a plain string like `'free'`, because no ad source enum exists.

## Known limits and open items

- A suspended paid ad is not stopped when its subscription ends, so it gets no grace period, return or deletion (`PLAN.md`, "Known limits"). Needs a product decision.
- After a long tick outage the 24 h and 6 h choice warnings, and the 7 day and 1 day reminders, can go out together, once each.
- The day-5 reminder still goes out while a choice window is open.
- The new mail text was checked through the renderer and `EmailLayoutTest`, not in Gmail or Outlook. The same open manual check as Epic 11.
- Edits and moves of a paid ad check the media cap only when the ad is written.
- ClickUp: the FE and UI sub-tasks of Epic 4 are still open, so the stories stay `in progress`.
