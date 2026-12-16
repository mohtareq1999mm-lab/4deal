<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Models\Package;

/**
 * The Admin view of a package: names in both languages, on sale or not.
 *
 * @property Package $resource
 */
class PackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $package = $this->resource;

        return [
            'id' => $package->id,
            'name' => ['ar' => $package->getTranslation('name', 'ar', false) ?: null, 'en' => $package->getTranslation('name', 'en', false) ?: null],
            'price' => $package->price,
            'ads_count' => $package->ads_count,
            'period_days' => $package->period_days,
            'is_on_sale' => $package->is_on_sale,
        ] + self::rights($package);
    }

    /**
     * Rights and media limits, shared by the Admin and public views.
     *
     * @return array<string, mixed>
     */
    public static function rights(Package $package): array
    {
        return [
            'home_page_slots' => $package->home_page_slots,
            'top_of_category' => $package->top_of_category,
            'related_ads' => $package->related_ads,
            'unlocked_category_ids' => $package->unlocked_category_ids,
            'max_images_per_ad' => $package->max_images_per_ad,
            'max_videos_per_ad' => $package->max_videos_per_ad,
            'ad_limits' => $package->ad_limits ?? [],
        ];
    }
}
