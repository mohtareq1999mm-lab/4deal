<?php

namespace Modules\Locations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Locations\Models\Location;

/**
 * @property Location $resource
 */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'parent_id' => $this->resource->parent_id,
            'name' => ['ar' => $this->resource->getTranslation('name', 'ar', false) ?: null, 'en' => $this->resource->getTranslation('name', 'en', false) ?: null],
            'position' => $this->resource->position,
            'is_hidden' => $this->resource->hidden_at !== null,
        ];
    }
}
