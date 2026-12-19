<?php

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Identity\Models\User;

/**
 * One use of a coupon by one User for one payment request (D2, D9). The request id is a plain number (D20).
 *
 * @property int $id
 * @property int $coupon_id
 * @property int $user_id
 * @property int $payment_request_id
 * @property CouponUseState $state
 * @property Carbon $reserved_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $released_at
 */
class CouponUse extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'state' => CouponUseState::class,
            'reserved_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
