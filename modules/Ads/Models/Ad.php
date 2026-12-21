<?php

namespace Modules\Ads\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;
use Modules\Ads\Database\Factories\AdFactory;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Support\AdSearchDocument;
use Modules\Catalog\Models\Category;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Subscriptions\Models\Subscription;

/**
 * An ad (D16 to D23). Deletion is a soft delete; `published_at` not null means it was approved at least once.
 *
 * @property int $id
 * @property int $user_id
 * @property int $category_id
 * @property int $area_id
 * @property AdStatus $status
 * @property string $source
 * @property int|null $subscription_id
 * @property int|null $subscription_position
 * @property bool $show_on_home_page
 * @property int $review_count
 * @property int $good_review_count
 * @property numeric-string|float $rating_average
 * @property string $title
 * @property string $description
 * @property int|null $price
 * @property string|null $phone
 * @property string|null $whatsapp
 * @property bool $show_phone
 * @property bool $show_whatsapp
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $stopped_at
 * @property int|null $queue_category_id
 * @property int|null $queue_position
 * @property int|null $queue_pin_position
 * @property Carbon|null $queue_first_entered_at
 * @property array<string, list<string>>|null $needs_edit
 * @property AdStatus|null $status_before_suspension
 * @property string|null $suspension_mode
 * @property string|null $suspension_reason
 * @property int $correction_count
 * @property string|null $rejection_reason
 * @property int|null $replaced_by_id
 * @property Carbon|null $submitted_at
 */
#[UseFactory(AdFactory::class)]
class Ad extends Model
{
    /** @use HasFactory<AdFactory> */
    use HasFactory, Searchable, SoftDeletes;

    protected $guarded = [];

    /**
     * Only a live ad can be on the home page: any stop (pause, expiry, suspension, rejection) frees the place (D21).
     */
    protected static function booted(): void
    {
        static::saving(function (Ad $ad): void {
            if ($ad->show_on_home_page && $ad->status !== AdStatus::Live) {
                $ad->show_on_home_page = false;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'show_on_home_page' => 'boolean',
            'status' => AdStatus::class,
            'status_before_suspension' => AdStatus::class,
            'show_phone' => 'boolean',
            'show_whatsapp' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'stopped_at' => 'datetime',
            'queue_first_entered_at' => 'datetime',
            'needs_edit' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * Only live, unexpired ads whose category chain and area are visible are in the search index (Epic 7 D4, D14).
     */
    public function shouldBeSearchable(): bool
    {
        return app(AdSearchDocument::class)->shouldBeSearchable($this);
    }

    /**
     * An ad whose status just changed may have been in the index, even when its date has passed or its category was
     * hidden since (the daily expire job runs after the date), so it is taken out when it is no longer searchable.
     * The original status cannot be read here: Scout runs this after the transaction commits, when it is already synced.
     */
    public function wasSearchableBeforeUpdate(): bool
    {
        return ! $this->wasRecentlyCreated && $this->wasChanged('status');
    }

    public function wasSearchableBeforeDelete(): bool
    {
        return $this->status === AdStatus::Live;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return app(AdSearchDocument::class)->toArray($this);
    }

    /**
     * @param  Builder<Ad>  $query
     * @return Builder<Ad>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('fieldValues')->where('status', AdStatus::Live->value)->where('expires_at', '>', now());
    }

    /**
     * The status a suspended ad returns to (D27): the one it had before, or `expired` when its date has passed.
     */
    public function statusAfterSuspension(): AdStatus
    {
        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return AdStatus::Expired;
        }

        return $this->status_before_suspension ?? AdStatus::Live;
    }

    /**
     * The attributes that lift a suspension and return the ad to `statusAfterSuspension()`.
     *
     * @return array<string, mixed>
     */
    public function suspensionLifted(): array
    {
        return [
            'status' => $this->statusAfterSuspension(),
            'status_before_suspension' => null,
            'suspension_mode' => null,
            'suspension_reason' => null,
            'correction_count' => 0,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The restricted categories the ad's subscription unlocks; none for a free ad.
     *
     * @return list<int>
     */
    public function unlockedCategoryIds(): array
    {
        return $this->subscription_id === null ? [] : $this->subscription->unlocked_category_ids;
    }

    /**
     * The media counts of the ad's place in its subscription; null for a free ad or an ad that holds no place.
     *
     * @return array{images: int|null, videos: int|null}|null
     */
    public function mediaCaps(): ?array
    {
        return $this->subscription_id === null || $this->subscription_position === null ? null : $this->subscription->mediaCaps($this->subscription_position);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'area_id');
    }

    /**
     * @return HasOne<HomePlacement, $this>
     */
    public function currentHomePlacement(): HasOne
    {
        return $this->hasOne(HomePlacement::class)->current();
    }

    /**
     * @return HasMany<AdRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(AdRevision::class);
    }

    /**
     * @return HasOne<AdRevision, $this>
     */
    public function openRevision(): HasOne
    {
        return $this->hasOne(AdRevision::class)->where('status', 'open');
    }

    /**
     * The newest revision, whatever its status (the owner sees an open or a rejected one).
     *
     * @return HasOne<AdRevision, $this>
     */
    public function latestRevision(): HasOne
    {
        return $this->hasOne(AdRevision::class)->latestOfMany();
    }

    /**
     * @return HasMany<AdFieldValue, $this>
     */
    public function fieldValues(): HasMany
    {
        return $this->hasMany(AdFieldValue::class);
    }

    /**
     * @return HasMany<AdMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(AdMedia::class)->orderBy('position');
    }
}
