<?php

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $subject_type
 * @property string $subject_id
 * @property string $milestone
 * @property CarbonImmutable $sent_at
 */
class NotificationReminder extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime'];
    }
}
