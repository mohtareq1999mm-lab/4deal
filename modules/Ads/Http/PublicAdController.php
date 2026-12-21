<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Enums\ContactEventType;
use Modules\Ads\Http\Requests\ContactEventRequest;
use Modules\Ads\Http\Resources\PublicAdResource;
use Modules\Ads\Services\PublicAdService;
use Modules\Identity\Models\User;

class PublicAdController extends Controller
{
    public function __construct(private PublicAdService $ads) {}

    /**
     * Show a public ad
     *
     * Open to visitors. `{ad}` is the ad number or `{number}-{anything}`; only the number is used. The answer carries the canonical `path` (`/ads/{id}-{slug}`, Arabic letters kept); the frontend redirects when the address differs. Contact numbers are never in this response, only `contact.has_phone` and `contact.has_whatsapp`. An ad whose category (or any ancestor) or area (or its governorate) is hidden answers 404 like a missing ad (Epic 7 D14); the same holds for the contact reveal and the contact events.
     *
     * `related_ads`: only ads of the same leaf category (no parent fallback) that are live, visible and unexpired, under a running subscription whose package has `related_ads`; free ads never fill the gap. The category picks 7 at random every 10 minutes (the same for every viewer); the viewed ad is dropped and up to 6 are returned.
     *
     * Only a `live` ad that has not passed `expires_at` is public; pending, paused, rejected, expired, suspended and deleted ads answer 404.
     *
     * **Permission:** none (public).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such ad, or it is not public.
     *
     * **Tests:** TC-E3-09-01, TC-E3-09-02, TC-E3-10-02, TC-E3-10-03, TC-E7-07-01, TC-E7-07-02, TC-E7-07-03, TC-E7-07-04, TC-E8-06-01 to TC-E8-06-06, TC-E9-01-08.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The public ad: `id`, `path`, `title`, `description`, `price`, `category`, `area`, `contact` (`has_phone`, `has_whatsapp`), `values`, `gallery`, `media`, `is_featured` (published under a subscription), `rating` (`ad_stars`, `ad_review_count`, `advertiser_stars`, `advertiser_review_count`: average stars of the approved reviews of this ad and of every ad of its advertiser; stars are null when their count is 0), `related_ads` (up to 6 ad cards from the same leaf category), `published_at`, `expires_at`; `seo` (`title`, `description` from title, area and price, never contact details) follows `area`.')]
    public function show(string $ad): JsonResponse
    {
        return ApiResponse::success(new PublicAdResource($this->ads->find((int) $ad)));
    }

    /**
     * Reveal the contact numbers
     *
     * Returns the numbers the owner chose to show (`phone`, `whatsapp`; a hidden or missing number is `null`) and records a `reveal` event. Signed-in users only; limited to 30 requests a minute per user, shared with `POST /ads/{ad}/contact-events`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such ad, or it is not public.
     * - 401 `auth.unauthenticated`: no valid user token.
     * - 429 `http.too_many_requests`: over the limit.
     *
     * **Tests:** TC-E3-09-03, TC-E3-09-04, TC-E3-09-05, TC-E3-09-06, TC-E3-09-07, TC-E7-07-04.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The shown numbers: `{phone, whatsapp}`.')]
    public function reveal(Request $request, string $ad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success($this->ads->reveal($user, (int) $ad));
    }

    /**
     * Record a contact press
     *
     * Records that the signed-in user pressed `whatsapp` or `call` on a public ad, as an event of its own (a reveal is recorded by `POST /ads/{ad}/contact`). Same limit as the reveal.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `type` is missing or not `whatsapp` or `call`.
     * - 404 `http.not_found`: no such ad, or it is not public.
     * - 401 `auth.unauthenticated`: no valid user token.
     * - 429 `http.too_many_requests`: over the limit.
     *
     * **Tests:** TC-E3-09-05, TC-E3-09-06, TC-E3-09-07, TC-E7-07-04.
     *
     * @errors validation.failed http.not_found
     */
    #[Response(200, 'A confirmation message.')]
    public function recordEvent(ContactEventRequest $request, string $ad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $this->ads->recordPress($user, (int) $ad, ContactEventType::from($request->validated('type')));

        return ApiResponse::message('ad_contact_event_recorded');
    }
}
