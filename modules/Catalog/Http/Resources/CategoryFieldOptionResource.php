<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Models\CategoryFieldOption;

/**
 * @property CategoryFieldOption $resource
 */
class CategoryFieldOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => ['ar' => (($text = $this->resource->getTranslation('name', 'ar', false)) === '' ? null : $text), 'en' => (($text = $this->resource->getTranslation('name', 'en', false)) === '' ? null : $text)],
            'position' => $this->resource->position,
            'is_hidden' => $this->resource->hidden_at !== null,
        ];
    }
}
