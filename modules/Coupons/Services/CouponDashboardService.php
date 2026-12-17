<?php

namespace Modules\Coupons\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Coupons\Enums\CouponStatus;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Repositories\CouponRepository;

/**
 * The Admin coupon dashboard (D12, D14): a paged list with counts by status, and one coupon with who used it.
 */
class CouponDashboardService
{
    public function __construct(private CouponRepository $coupons) {}

    /**
     * @return array{page: LengthAwarePaginator<int, Coupon>, counts: array{unused: int, reserved: int, used: int, expired: int, disabled: int}}
     */
    public function list(int $perPage, ?int $partnerId, ?int $batchId, ?CouponStatus $status): array
    {
        return [
            'page' => $this->coupons->paginateFiltered($perPage, $partnerId, $batchId, $status),
            'counts' => $this->coupons->countsForFilter($partnerId, $batchId),
        ];
    }

    /**
     * @throws ModelNotFoundException 404 for an unknown id
     */
    public function detail(int $id): Coupon
    {
        return $this->coupons->findWithDetail($id) ?? throw (new ModelNotFoundException)->setModel(Coupon::class, [$id]);
    }
}
