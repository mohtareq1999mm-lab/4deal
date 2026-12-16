<?php

namespace Modules\Subscriptions\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Subscriptions\Http\Resources\PublicPackageResource;
use Modules\Subscriptions\Services\PackageService;
use Modules\Subscriptions\Support\SubscriptionDocExamples;

class PublicPackageController extends Controller
{
    public function __construct(private PackageService $packages) {}

    /**
     * List packages on sale
     *
     * Paid packages on sale, ordered by price then id, each with its price, ad count, period and rights. There is no free package: the free allowance is not a package. `name` is plain text in the request language (`Accept-Language`), Arabic when the English name is missing.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** none besides the common rate limit (429 `http.too_many_requests`).
     *
     * **Tests:** TC-E4-01-03, TC-E4-01-05, TC-E4-01-07.
     */
    #[Response(200, 'Packages on sale, cheapest first.', type: 'array{success: true, data: list<array{id: int, name: string, price: int, ads_count: int, period_days: int, home_page_slots: int, top_of_category: bool, related_ads: bool, unlocked_category_ids: list<int>, max_images_per_ad: int|null, max_videos_per_ad: int|null, ad_limits: list<array{ad_number: int, max_images_per_ad: int|null, max_videos_per_ad: int|null}>}>, request_id: string}', examples: [SubscriptionDocExamples::PUBLIC_PACKAGE_LIST_OK])]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(PublicPackageResource::collection($this->packages->onSale()));
    }
}
