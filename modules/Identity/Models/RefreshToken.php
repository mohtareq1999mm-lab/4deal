<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $family_id
 * @property string $subject_type
 * @property int $subject_id
 * @property Carbon|null $replaced_at
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 */
class RefreshToken extends Model
{
    protected $guarded = [];

    /**
     * Only this hash of a refresh token is stored.
     */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    protected function casts(): array
    {
        return [
            'replaced_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
