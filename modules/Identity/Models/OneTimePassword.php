<?php

namespace Modules\Identity\Models;

use Modules\Identity\Enums\VerificationPurpose;
use Spatie\OneTimePasswords\Models\OneTimePassword as BaseOneTimePassword;

/**
 * A one-time code owned by an account. The package column `password` holds only an HMAC of the code (ADR 0009).
 *
 * @property string $password
 * @property VerificationPurpose $purpose
 * @property string|null $email
 * @property string|null $challenge_id
 * @property int $attempts
 * @property int $authenticatable_id
 */
class OneTimePassword extends BaseOneTimePassword
{
    protected $casts = [
        'origin_properties' => 'array',
        'expires_at' => 'datetime',
        'purpose' => VerificationPurpose::class,
    ];

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
