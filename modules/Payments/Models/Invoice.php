<?php

namespace Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * The frozen copy of what an invoice shows, written once inside the approval transaction (D10, D11, D23). It is an
 * internal document, not a tax invoice. Only `pdf_path` is filled in later.
 *
 * @property int $id
 * @property string $number `INV-{Cairo year}-{000001}`.
 * @property int $user_id
 * @property int $payment_request_id
 * @property int $subscription_id
 * @property string $user_name
 * @property string|null $user_email
 * @property string|null $user_mobile
 * @property array{ar: string, en: ?string} $package_name
 * @property int $ads_count
 * @property int $period_days
 * @property array{ar: string, en: ?string}|null $method_name Null when the request had no method (Epic 6, D13).
 * @property int $price
 * @property int $discount
 * @property int $total
 * @property int|null $coupon_id The coupon used, frozen with its code and discount terms (Epic 6, D8).
 * @property string|null $coupon_code
 * @property string|null $coupon_discount_type percent or
 * @property int|null $coupon_discount_value
 * @property string $locale
 * @property string|null $signature_path Path on the private disk, as it was when the invoice was issued.
 * @property Carbon $issued_at
 * @property string|null $pdf_path
 */
class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'package_name' => 'array',
            'method_name' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
