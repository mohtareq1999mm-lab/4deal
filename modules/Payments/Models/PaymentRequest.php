<?php

namespace Modules\Payments\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Payments\Database\Factories\PaymentRequestFactory;
use Modules\Payments\Enums\PaymentRequestStatus;

/**
 * A user's request to buy a package, with the proof of payment (D5 to D8). The package terms and the payment method are
 * copies taken at submission. The row and its proof file are never deleted (D22).
 *
 * @property int $id
 * @property int $user_id
 * @property int $package_id
 * @property PaymentRequestStatus $status
 * @property array<string, mixed> $package_snapshot `name` plus every field of `Subscription::COPIED_FIELDS`.
 * @property string $method_id
 * @property array{id: string, type: string, name: array{ar: string, en: ?string}, instructions: array{ar: string, en: ?string}, account_number: string, enabled: bool} $method
 * @property int $price
 * @property int $discount
 * @property int $total
 * @property string $proof_path
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[UseFactory(PaymentRequestFactory::class)]
class PaymentRequest extends Model
{
    /** @use HasFactory<PaymentRequestFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => PaymentRequestStatus::class,
            'package_snapshot' => 'array',
            'method' => 'array',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === PaymentRequestStatus::Pending;
    }
}
