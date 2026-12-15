<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Models\Ad;

/**
 * An ad in the Admin list. Load `category` and `user` first.
 *
 * @property Ad $resource
 */
class AdminAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;

        return [
            'id' => $ad->id,
            'status' => $ad->status->value,
            'title' => $ad->title,
            'price' => $ad->price,
            'category' => ['id' => $ad->category_id, 'name' => $ad->category->getTranslation('name', app()->getLocale()) ?: $ad->category->getTranslation('name', 'ar')],
            'area_id' => $ad->area_id,
            'owner' => ['id' => $ad->user_id, 'name' => $ad->user->name],
            'published_at' => $ad->published_at?->toIso8601String(),
            'expires_at' => $ad->expires_at?->toIso8601String(),
            'submitted_at' => $ad->submitted_at?->toIso8601String(),
        ];
    }
}
