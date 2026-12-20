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
     * Open to visitors, no login; the general `api` limit (240 a minute per IP). With `q` the ads are ordered by how well they match (title, then field values, then description; Arabic and English; spelling variants and digit sets count as the same). Without `q` the category page order applies (see `sort`). Only live, unexpired ads in a visible category and area are found. Each result is the fixed ad card: `id`, `path`, `title`, `price` (null when none), `image` (first gallery image URL, null when none), `area` and `governorate` (names in the reader's language), `published_at`, `is_featured` (published under a subscription) and `is_new` (published less than 24 hours ago). Contact details are never in a result. Filters (all of them must hold, and they combine with `q`): `category` (the category and every leaf below it), `area` (an area, or a governorate with all its areas) and `filters[<field id>]` for the fields the Admin marked filterable on the category (own or inherited; `category` is required with them). Number and date fields: `filters[<id>][min]` and `filters[<id>][max]` (numbers accept Arabic digits; dates are `YYYY-MM-DD`). Single choice: `filters[<id>]=<option id>` or a list of option ids (any of them). Multi choice: a list of option ids (an ad with any of them). Yes or no: `filters[<id>]=1` or `0` (`true` and `false` also work). An ad with no value for a filtered field is not returned. `sort` (`relevance`, `category`, `newest`, `price_asc`, `price_desc`, `featured`, `good_reviews`) orders the results; the default is `relevance` with `q` and `category` without.
     *
     * **Permission:** none (public).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `q` is longer than 200 characters, or `page` or `per_page` is out of range; `sort` is not one of the values above; `category` or `area` is unknown or hidden (a hidden parent counts); `filters` come without `category`; a `filters.<id>` key is a field that is hidden, not filterable, not in the category, or has a bad value, a hidden option or an option of another field.
     * - 503 `search.unavailable`: the search engine does not answer within about 2 seconds. The answer has the header `Retry-After: 30`. Every other endpoint keeps working.
     *
     * **Tests:** TC-E7-03-01 to TC-E7-03-08, TC-E7-04-01 to TC-E7-04-04, TC-E7-05-01 to TC-E7-05-05, TC-E7-02-01, TC-E7-02-04, TC-E7-02-05, TC-E7-02-06, TC-E7-02-07, TC-E7-02-08, TC-E7-06-01, TC-E7-06-02, TC-E7-06-03.
     *
     * @errors validation.failed search.unavailable
     */
    #[Response(200, 'A page of ad cards (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(SearchAdsRequest $request): JsonResponse
    {
        $page = $this->search->search(
            $request->validated('q'),
            (int) $request->validated('page', 1),
            ApiResponse::perPage($request, 20),
            $request->integer('category') ?: null,
            $request->integer('area') ?: null,
            (array) $request->validated('filters', []),
            $request->validated('sort'),
        );

        return ApiResponse::success(AdCardResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }
}
