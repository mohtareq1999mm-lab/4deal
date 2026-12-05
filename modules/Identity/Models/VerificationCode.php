<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Identity\Enums\VerificationPurpose;

/**
 * @property string $email
 * @property string|null $challenge_id
 * @property string $code_hmac
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property Carbon|null $cancelled_at
 */
class VerificationCode extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'purpose' => VerificationPurpose::class,
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
