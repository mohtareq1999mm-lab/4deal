<?php

namespace Modules\Subscriptions\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Ads\Models\Ad;
use Modules\Identity\Models\User;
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
 * @property Carbon|null $choice_ends_at
 * @property int|null $ads_used Set by `withCount` on the repository reads that show a card.
 */
#[UseFactory(SubscriptionFactory::class)]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    protected $guarded = [];

    /**
     * The package values a subscription copies at grant (D30). Epic 5's payment snapshot uses the same keys.
     *
     * @var list<string>
     */
    public const COPIED_FIELDS = ['name', 'price', 'ads_count', 'period_days', 'home_page_slots', 'top_of_category', 'related_ads', 'unlocked_category_ids', 'max_images_per_ad', 'max_videos_per_ad', 'ad_limits'];

    protected function casts(): array
    {
        return [
            'source' => SubscriptionSource::class,
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'choice_ends_at' => 'datetime',
            'name' => 'array',
            'top_of_category' => 'boolean',
            'related_ads' => 'boolean',
            'unlocked_category_ids' => 'array',
            'ad_limits' => 'array',
        ];
    }

    /**
     * Started and not ended (Epic 8 D9: a paid home placement ends with its subscription).
     *
     * @param  Builder<Subscription>  $query
     */
    public function scopeRunning($query): void
    {
        $query->where('status', SubscriptionStatus::Active->value)->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isRunning(): bool
    {
        return $this->status === SubscriptionStatus::Active && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Ad, $this>
     */
    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class);
    }

    /**
     * The media counts this subscription sets for the ad in a place (D3): the limit of that ad number, else the package
     * default, per kind; null means the category field and the settings decide.
     *
     * @return array{images: int|null, videos: int|null}
     */
    public function mediaCaps(int $position): array
    {
        $own = collect($this->ad_limits ?? [])->firstWhere('ad_number', $position) ?? [];

        return [
            'images' => $own['max_images_per_ad'] ?? $this->max_images_per_ad,
            'videos' => $own['max_videos_per_ad'] ?? $this->max_videos_per_ad,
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
