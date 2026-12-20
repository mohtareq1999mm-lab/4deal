<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Models\Ad;
use Modules\Ads\Support\AdSlug;
use Modules\Locations\Services\LocationRules;

/**
 * The fixed ad card (Epic 7 D10, D11): never contact details. Load `media` (the gallery images) first.
 *
 * @property Ad $resource
 */
class AdCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;
        $area = app(LocationRules::class)->describeArea($ad->area_id, app()->getLocale());
        $image = $ad->media->first();

        return [
            'id' => $ad->id,
            'path' => AdSlug::pathFor($ad->id, $ad->title),
            'title' => $ad->title,
            'price' => $ad->price,
            'image' => $image?->path === null ? null : Storage::disk('media')->url($image->path),
            'area' => $area['name'] ?? null,
            'governorate' => $area['governorate']['name'] ?? null,
            'published_at' => $ad->published_at?->toIso8601String(),
            'is_featured' => $ad->subscription_id !== null,
            'is_new' => $ad->published_at?->isAfter(now()->subDay()) ?? false,
        ];
    }
}
