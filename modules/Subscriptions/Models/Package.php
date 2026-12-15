<?php

namespace Modules\Subscriptions\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Subscriptions\Database\Factories\PackageFactory;
use Spatie\Translatable\HasTranslations;

/**
 * A paid package (D2, D9, D22, D3): a counter plus rights. Never deleted, only stopped (`is_on_sale` false).
 * `ad_limits` is a list of `{ad_number, max_images_per_ad, max_videos_per_ad}`, one entry per ad number.
 *
 * @property int $id
 * @property int $price
 * @property int $ads_count
 * @property int $period_days
 * @property bool $is_on_sale
 * @property int $home_page_slots
 * @property bool $top_of_category
 * @property bool $related_ads
 * @property list<int> $unlocked_category_ids
 * @property int|null $max_images_per_ad
 * @property int|null $max_videos_per_ad
 * @property list<array{ad_number: int, max_images_per_ad: int|null, max_videos_per_ad: int|null}>|null $ad_limits
 */
#[UseFactory(PackageFactory::class)]
class Package extends Model
{
    /** @use HasFactory<PackageFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_on_sale' => 'boolean',
            'top_of_category' => 'boolean',
            'related_ads' => 'boolean',
            'unlocked_category_ids' => 'array',
            'ad_limits' => 'array',
        ];
    }
}
