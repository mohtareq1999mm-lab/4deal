<?php

namespace Modules\Ads\Http\Resources;

use App\Support\Time\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Models\HomePlacement;

/**
 * A home slider placement for the Admin; hours are Cairo time. Load `ad` first.
 *
 * @property HomePlacement $resource
 */
class HomePlacementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $placement = $this->resource;
        $time = app(BusinessTime::class);

        return [
            'id' => $placement->id,
            'ad_id' => $placement->ad_id,
            'ad_title' => $placement->ad->title,
            'starts_at' => $time->toCairoHour($placement->starts_at),
            'ends_at' => $time->toCairoHour($placement->ends_at),
            'is_override' => $placement->is_override,
            'position' => $placement->position,
        ];
    }
}
