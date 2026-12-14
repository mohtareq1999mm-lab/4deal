<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A press on "show number", "call" or "WhatsApp" (D34).
 *
 * @property int $id
 * @property int $ad_id
 * @property int $user_id
 * @property string $type
 * @property Carbon $created_at
 */
class AdContactEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
}
