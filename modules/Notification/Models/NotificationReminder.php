<?php

namespace Modules\Notification\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $subject_type
 * @property string $subject_id
 * @property string $milestone
 * @property CarbonImmutable $claimed_at
 * @property string|null $notification_id
 * @property CarbonImmutable|null $sent_at
 */
class NotificationReminder extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['claimed_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime'];
    }
}
