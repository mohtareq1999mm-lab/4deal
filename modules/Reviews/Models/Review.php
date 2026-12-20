<?php

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Reviews\Enums\ReviewStatus;

/**
 * A user's review of an ad and its advertiser (Epic 9 D2 to D6). `ad_id`, `ad_stars` and `comment` are null after the ad is purged (D11).
 *
 * @property int $id
 * @property int|null $ad_id
 * @property int $user_id
 * @property int $advertiser_id
 * @property int|null $ad_stars
 * @property int|null $advertiser_stars
 * @property string|null $comment
 * @property ReviewStatus $status
 * @property string|null $rejection_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Review extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'ad_stars' => 'integer',
            'advertiser_stars' => 'integer',
            'status' => ReviewStatus::class,
        ];
    }
}
