<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Contracts\AdvertiserRatings;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Services\PublicAdService;
use Modules\Ads\Support\AdFieldValues;
use Modules\Ads\Support\AdSeo;
use Modules\Ads\Support\AdSlug;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Locations\Services\LocationRules;

/**
 * A public ad (D34 to D36): never a number, only whether one is shown. Load `category`, `fieldValues` and `media` first.
 * `rating` is the Epic 9 box (D12), only on this page, never on ad cards; `related_ads` is the cached pick of the leaf category (Epic 8 D11). The category is always visible here: an ad in a hidden category is not public (Epic 7 D14).
 *
 * @property Ad $resource
 */
class PublicAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;
        $language = app()->getLocale();
        $types = app(CategoryFieldValidator::class)->fieldTypes($ad->category);
        $media = $ad->media->groupBy(fn (AdMedia $item): int => (int) $item->category_field_id)->all();

        return [
            'id' => $ad->id,
            'path' => AdSlug::pathFor($ad->id, $ad->title),
            'title' => $ad->title,
            'description' => $ad->description,
            'price' => $ad->price,
            'category' => ['id' => $ad->category_id, 'name' => $ad->category->getTranslation('name', $language) ?: $ad->category->getTranslation('name', 'ar')],
            'area' => $area = app(LocationRules::class)->describeArea($ad->area_id, $language),
            'seo' => AdSeo::for($ad->title, $area['name'] ?? null, $ad->price),
            'contact' => [
                'has_phone' => $ad->show_phone && $ad->phone !== null,
                'has_whatsapp' => $ad->show_whatsapp && $ad->whatsapp !== null,
            ],
            'values' => (object) AdFieldValues::fromRows($ad->fieldValues, $types),
            'gallery' => $this->files($media[0] ?? null),
            'media' => (object) array_map(fn ($items): array => $this->files($items), array_diff_key($media, [0 => true])),
            'is_featured' => $ad->subscription_id !== null,
            'rating' => $this->rating($ad),
            'related_ads' => AdCardResource::collection(app(PublicAdService::class)->related($ad))->resolve($request),
            'published_at' => $ad->published_at?->toIso8601String(),
            'expires_at' => $ad->expires_at?->toIso8601String(),
        ];
    }

    /**
     * The rating box (Epic 9 D12): the ad numbers stored on the ad (D9) and the advertiser rating (D10). Stars are null when their count is 0.
     *
     * @return array{ad_stars: float|null, ad_review_count: int, advertiser_stars: float|null, advertiser_review_count: int}
     */
    private function rating(Ad $ad): array
    {
        $advertiser = app(AdvertiserRatings::class)->forAdvertiser($ad->user_id);

        return [
            'ad_stars' => $ad->review_count > 0 ? (float) $ad->rating_average : null,
            'ad_review_count' => (int) $ad->review_count,
            'advertiser_stars' => $advertiser['stars'],
            'advertiser_review_count' => $advertiser['count'],
        ];
    }

    /**
     * @param  iterable<AdMedia>|null  $items
     * @return list<array<string, mixed>>
     */
    private function files(?iterable $items): array
    {
        $files = [];

        foreach ($items ?? [] as $item) {
            $files[] = ['id' => $item->id, 'kind' => $item->kind, 'url' => $item->path === null ? $item->link : Storage::disk('media')->url($item->path)];
        }

        return $files;
    }
}
