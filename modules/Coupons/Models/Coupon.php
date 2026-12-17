<?php

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Coupons\Database\Factories\CouponFactory;
use Modules\Coupons\Enums\CouponStatus;
use Modules\Coupons\Enums\CouponUseState;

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
     * @return HasMany<CouponUse, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(CouponUse::class);
    }

    /**
     * Uses the batch still allows: reserved and confirmed uses count against the limit (D2).
     */
    public function usesLeft(): int
    {
        $held = $this->uses->filter(fn (CouponUse $use): bool => $use->state !== CouponUseState::Released)->count();

        return max(0, $this->batch->uses_per_coupon - $held);
    }

    /**
     * D12, first match wins: used, reserved, disabled, expired, unused.
     */
    public function status(): CouponStatus
    {
        $states = $this->uses->pluck('state');

        if ($states->contains(CouponUseState::Confirmed)) {
            return CouponStatus::Used;
        }

        if ($states->contains(CouponUseState::Reserved)) {
            return CouponStatus::Reserved;
        }

        if ($this->is_disabled || $this->batch->is_disabled) {
            return CouponStatus::Disabled;
        }

        return $this->batch->ends_at->isPast() ? CouponStatus::Expired : CouponStatus::Unused;
    }
}
