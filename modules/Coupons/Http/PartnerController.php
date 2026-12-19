<?php

namespace Modules\Coupons\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Http\Requests\PartnerRequest;
use Modules\Coupons\Http\Resources\PartnerResource;
use Modules\Coupons\Models\Partner;
use Modules\Coupons\Services\PartnerService;

class PartnerController extends Controller
{
    public function __construct(private PartnerService $partners) {}

    /**
     * List partners
     *
     * Every partner, hidden ones included, ordered by name. Each row shows `batches_count` and `coupon_counts` by status (`unused`, `reserved`, `used`, `expired`, `disabled`). Paged (`page`, `per_page`).
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E6-01-01, TC-E6-01-06.
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->partners->paginate(ApiResponse::perPage($request));

        return ApiResponse::success(PartnerResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * One partner
     *
     * The partner with its contact details, `is_hidden`, `batches_count` and `coupon_counts` by status.
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found` when there is no such partner.
     *
     * **Tests:** TC-E6-01-01, TC-E6-01-06.
     *
     * @errors http.not_found
     */
    public function show(Partner $partner): JsonResponse
    {
        return ApiResponse::success(new PartnerResource($this->partners->withCounts($partner)));
    }

    /**
     * Create a partner
     *
     * A business the coupons are made for. Name required (not translated, unique ignoring case, up to 100 characters); contact name, phone, email and note are optional. It starts shown. Audited as `partner.created`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: name missing, too long or already used (ignoring case); an email that is not valid.
     *
     * **Tests:** TC-E6-01-01, TC-E6-01-02, TC-E6-01-06.
     *
     * @errors validation.failed
     */
    public function store(PartnerRequest $request): JsonResponse
    {
        return ApiResponse::success(new PartnerResource($this->partners->create($this->admin($request), $request->validated())), status: 201);
    }

    /**
     * Edit a partner
     *
     * Replaces the partner's details (an optional field left out is cleared). Whether the partner is hidden does not change here. Existing batches and coupons are not affected. Audited as `partner.updated` with the changed fields; an edit that changes nothing is not audited.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: same rules as creating a partner.
     * - 404 `http.not_found`: unknown partner id.
     *
     * **Tests:** TC-E6-01-02, TC-E6-01-03, TC-E6-01-06.
     *
     * @errors validation.failed http.not_found
     */
    public function update(PartnerRequest $request, Partner $partner): JsonResponse
    {
        return ApiResponse::success(new PartnerResource($this->partners->update($this->admin($request), $partner, $request->validated())));
    }

    /**
     * Hide a partner
     *
     * A hidden partner gets no new coupon batches; its existing coupons keep working. Hiding a hidden partner changes and audits nothing. Audited as `partner.hidden`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E6-01-04, TC-E6-01-06.
     *
     * @errors http.not_found
     */
    public function hide(Request $request, Partner $partner): JsonResponse
    {
        return ApiResponse::success(new PartnerResource($this->partners->hide($this->admin($request), $partner)));
    }

    /**
     * Show a partner again
     *
     * The partner can get new coupon batches again. Showing a shown partner changes and audits nothing. Audited as `partner.shown`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E6-01-04, TC-E6-01-06.
     *
     * @errors http.not_found
     */
    public function unhide(Request $request, Partner $partner): JsonResponse
    {
        return ApiResponse::success(new PartnerResource($this->partners->unhide($this->admin($request), $partner)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
