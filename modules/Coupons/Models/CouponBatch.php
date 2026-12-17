<?php

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Coupons\Database\Factories\CouponBatchFactory;

/**
 * Many coupons made at once for a partner, with one discount, dates, limits and packages (D2, D4, D7). Never deleted (D10).
 *
 * @property int $id
 * @property int $partner_id
 * @property string $name
 * @property int $quantity
 * @property string $prefix
 * @property int $digits
 * @property string $discount_type `percent` or `fixed`.
 * @property int $discount_value
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $uses_per_coupon
 * @property list<int> $package_ids
 * @property bool $is_disabled
 * @property array{unused: int, reserved: int, used: int, expired: int, disabled: int}|null $coupon_counts Set by the service, not stored.
 */
#[UseFactory(CouponBatchFactory::class)]
class CouponBatch extends Model
{
    /** @use HasFactory<CouponBatchFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'package_ids' => 'array',
            'is_disabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
