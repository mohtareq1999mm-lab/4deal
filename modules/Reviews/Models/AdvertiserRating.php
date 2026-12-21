<?php

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An advertiser's stored rating (Epic 9 D10): the average and number of approved reviews with advertiser stars, across all their ads.
 *
 * @property int $advertiser_id
 * @property numeric-string|float $average
 * @property int $count
 */
class AdvertiserRating extends Model
{
    protected $primaryKey = 'advertiser_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['average' => 'decimal:2', 'count' => 'integer'];
    }
}
