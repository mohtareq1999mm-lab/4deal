<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Ads\Database\Factories\HomePlacementFactory;
use Modules\Subscriptions\Models\Subscription;

/**
 * An ad's place in the home slider (Epic 8 D9, D17). Current means not ended by hand and not past its end time; a paid
 * placement also needs its subscription to be running. An ad has at most one current placement.
 *
 * @property int $id
 * @property int $ad_id
 * @property int|null $subscription_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $position
 * @property bool $is_override
 * @property int|null $created_by_admin_id
 * @property Carbon|null $ended_at
 * @property Ad $ad
 */
#[UseFactory(HomePlacementFactory::class)]
class HomePlacement extends Model
{
    /** @use HasFactory<HomePlacementFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'ended_at' => 'datetime', 'is_override' => 'boolean'];
    }

    /**
     * @return BelongsTo<Ad, $this>
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Placements not ended and not past their end time; a paid one only while its subscription runs.
     *
     * @param  Builder<HomePlacement>  $query
     */
    public function scopeCurrent($query): void
    {
        $query->whereNull('ended_at')->where('ends_at', '>', now())
            ->where(fn ($query) => $query->where('is_override', true)->orWhereHas('subscription', fn ($subscription) => $subscription->running()));
    }
}
