<?php

namespace Modules\Coupons\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Http\Requests\CreateCouponBatchRequest;
use Modules\Coupons\Http\Requests\UpdateCouponBatchRequest;
use Modules\Coupons\Http\Resources\CouponBatchResource;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Services\CouponBatchService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CouponBatchController extends Controller
{
    public function __construct(private CouponBatchService $batches) {}

    /**
     * List coupon batches
     *
     * Newest first, each with `coupon_counts` by status. Filter with `partner_id`. Paged (`page`, `per_page`).
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E6-01-05, TC-E6-02-10.
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->batches->paginate(ApiResponse::perPage($request), $request->filled('partner_id') ? $request->integer('partner_id') : null);

        return ApiResponse::success(CouponBatchResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * One coupon batch
     *
     * The batch with its terms and `coupon_counts` by status (`unused`, `reserved`, `used`, `expired`, `disabled`).
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found` when there is no such batch.
     *
     * **Tests:** TC-E6-01-05, TC-E6-02-10.
     *
     * @errors http.not_found
     */
    public function show(CouponBatch $batch): JsonResponse
    {
        return ApiResponse::success(new CouponBatchResource($this->batches->withCounts($batch)));
    }

    /**
     * Create a coupon batch
     *
     * Makes `quantity` unique coupons for a partner in one transaction (all or none): the prefix plus random digits, unique across the platform. The discount, dates, uses per coupon and packages are fixed afterwards (only the name and end date change). Audited as `coupon_batch.created`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a missing or invalid field, a hidden or unknown partner, an unknown package, a percentage above 100, an end date before the start or in the past.
     *
     * **Tests:** TC-E6-02-01 to TC-E6-02-06, TC-E6-01-04.
     *
     * @errors validation.failed
     */
    public function store(CreateCouponBatchRequest $request): JsonResponse
    {
        /** @var array{partner_id: int, name: string, quantity: int, prefix: string, digits: int, discount_type: string, discount_value: int, starts_at: string, ends_at: string, uses_per_coupon: int, package_ids: list<int>} $values */
        $values = $request->values();

        return ApiResponse::success(new CouponBatchResource($this->batches->create($this->admin($request), $values)), status: 201);
    }

    /**
     * Edit a coupon batch
     *
     * Only `name` and `ends_at` change. Any other field is a 422. Audited as `coupon_batch.updated` with the changed fields.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: another field sent, or an end date before the start or in the past.
     * - 404 `http.not_found`: unknown batch id.
     *
     * **Tests:** TC-E6-02-07, TC-E6-02-10.
     *
     * @errors validation.failed http.not_found
     */
    public function update(UpdateCouponBatchRequest $request, CouponBatch $batch): JsonResponse
    {
        /** @var array{name?: string, ends_at?: string} $values */
        $values = $request->validated();

        return ApiResponse::success(new CouponBatchResource($this->batches->update($this->admin($request), $batch, $values)));
    }

    /**
     * Disable a coupon batch
     *
     * No new uses of any coupon of the batch; reserved and used uses stay. There is no delete. Disabling a disabled batch changes and audits nothing. Audited as `coupon_batch.disabled`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E6-02-08, TC-E6-02-10.
     *
     * @errors http.not_found
     */
    public function disable(Request $request, CouponBatch $batch): JsonResponse
    {
        return ApiResponse::success(new CouponBatchResource($this->batches->disable($this->admin($request), $batch)));
    }

    /**
     * Download a batch's codes (CSV)
     *
     * Streams a CSV file (not JSON), `text/csv`: a header row `code,status`, then one row per coupon in creation order. Every download is audited as `coupon_batch.exported`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E6-02-09, TC-E6-02-10.
     *
     * @errors http.not_found
     */
    public function codes(Request $request, CouponBatch $batch): StreamedResponse
    {
        $rows = $this->batches->exportCodes($this->admin($request), $batch);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['code', 'status']);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "coupon-batch-$batch->id-codes.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
