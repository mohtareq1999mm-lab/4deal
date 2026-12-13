<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\FieldTypes\FieldType;

/**
 * @property FieldType $resource
 */
class FieldTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource->key(),
            'name' => __('catalog::field_types.'.$this->resource->key()),
            'settings' => $this->resource->settings(),
            'can_be_filterable' => $this->resource->canBeFiltered(),
            'has_options' => $this->resource->hasOptions(),
        ];
    }
}
