<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $admin_id
 * @property string $code_hash
 * @property Carbon|null $used_at
 */
class AdminBackupCode extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    /** HMAC with the app key. The codes are random and long, so a keyed hash is enough. */
    public static function hash(string $code): string
    {
        return hash_hmac('sha256', strtoupper(trim($code)), config('app.key'));
    }
}
