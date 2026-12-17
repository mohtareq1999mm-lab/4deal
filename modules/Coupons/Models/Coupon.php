<?php

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Coupons\Database\Factories\CouponFactory;
use Modules\Coupons\Enums\CouponStatus;

/**
 * One code of a batch. Never deleted (D10).
 *
 * @property int $id
 * @property int $coupon_batch_id
 * @property string $code
 * @property bool $is_disabled
 */
#[UseFactory(CouponFactory::class)]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_disabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CouponBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(CouponBatch::class, 'coupon_batch_id');
    }

    /**
     * D12, first match wins.
     * shortcut: used and reserved need coupon uses (#93); until then they never match.
     */
    public function status(): CouponStatus
    {
        if ($this->is_disabled || $this->batch->is_disabled) {
            return CouponStatus::Disabled;
        }

        return $this->batch->ends_at->isPast() ? CouponStatus::Expired : CouponStatus::Unused;
    }
}
