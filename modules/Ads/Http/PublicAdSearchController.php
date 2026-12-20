<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Ads\Http\Requests\SearchAdsRequest;
use Modules\Ads\Http\Resources\AdCardResource;
use Modules\Ads\Services\PublicAdSearchService;

class PublicAdSearchController extends Controller
{
    public function __construct(private PublicAdSearchService $search) {}

    /**
     * Search ads
     *
     * Open to visitors, no login; the general `api` limit (240 a minute per IP). With `q` the ads are ordered by how well they match (title, then field values, then description; Arabic and English; spelling variants and digit sets count as the same). Without `q` the newest ads come first. Only live, unexpired ads in a visible category and area are found. Each result is the fixed ad card: `id`, `path`, `title`, `price` (null when none), `image` (first gallery image URL, null when none), `area` and `governorate` (names in the reader's language), `published_at`, `is_featured` (published under a subscription) and `is_new` (published less than 24 hours ago). Contact details are never in a result. Filters, category order and sorting come in later tickets of Epic 7.
     *
     * **Permission:** none (public).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `q` is longer than 200 characters, or `page` or `per_page` is out of range.
     * - 503 `search.unavailable`: the search engine does not answer within about 2 seconds. The answer has the header `Retry-After: 30`. Every other endpoint keeps working.
     *
     * **Tests:** TC-E7-02-01, TC-E7-02-04, TC-E7-02-05, TC-E7-02-06, TC-E7-02-07, TC-E7-02-08, TC-E7-06-01, TC-E7-06-02, TC-E7-06-03.
     *
     * @errors validation.failed search.unavailable
     */
    #[Response(200, 'A page of ad cards (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(SearchAdsRequest $request): JsonResponse
    {
        $page = $this->search->search($request->validated('q'), (int) $request->validated('page', 1), ApiResponse::perPage($request, 20));

        return ApiResponse::success(AdCardResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }
}
