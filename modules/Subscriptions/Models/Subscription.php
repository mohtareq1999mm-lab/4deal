<?php

namespace Modules\Subscriptions\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Subscriptions\Database\Factories\SubscriptionFactory;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;

/**
 * One grant of a package to a user (D4). Every package value and right is a copy taken at grant; `starts_at` and
 * `ends_at` are UTC and stay null for a purchase until its first ad is published or day 8 (#66).
 *
 * @property int $id
 * @property int $user_id
 * @property int $package_id
 * @property SubscriptionSource $source
 * @property SubscriptionStatus $status
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property array{ar?: string, en?: string} $name
 * @property int $price
 * @property int $ads_count
 * @property int $period_days
 * @property int $home_page_slots
 * @property bool $top_of_category
 * @property bool $related_ads
 * @property list<int> $unlocked_category_ids
 * @property int|null $max_images_per_ad
 * @property int|null $max_videos_per_ad
 * @property list<array{ad_number: int, max_images_per_ad: int|null, max_videos_per_ad: int|null}>|null $ad_limits
 */
#[UseFactory(SubscriptionFactory::class)]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'source' => SubscriptionSource::class,
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'name' => 'array',
            'top_of_category' => 'boolean',
            'related_ads' => 'boolean',
            'unlocked_category_ids' => 'array',
            'ad_limits' => 'array',
        ];
    }

    /**
     * The package name in a language, Arabic when that one is missing.
     */
    public function nameIn(string $locale): string
    {
        return $this->name[$locale] ?? $this->name['ar'] ?? '';
    }

    /**
     * First day as a business-day (Africa/Cairo) date, as shown to people.
     */
    public function startsOn(): ?string
    {
        return $this->starts_at?->copy()->setTimezone(config('app.business_timezone'))->format('Y-m-d');
    }

    /**
     * Last day as a business-day (Africa/Cairo) date, as shown to people.
     */
    public function endsOn(): ?string
    {
        return $this->ends_at?->copy()->setTimezone(config('app.business_timezone'))->format('Y-m-d');
    }
}
