<?php

namespace Modules\Identity\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Models\User;
use Modules\Locations\Services\LocationRules;

/**
 * @property User $resource
 */
class AccountResource extends JsonResource
{
    /**
     * @return array{id: int, email: string, mobile: string|null, mobile_missing: bool, locale: string, area: array{id: int, name: string, governorate: array{id: int, name: string}}|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'email' => $this->resource->email,
            'mobile' => $this->resource->mobile,
            'mobile_missing' => $this->resource->mobile === null,
            'locale' => $this->resource->locale,
            'area' => app(LocationRules::class)->describeArea($this->resource->area_id, app()->getLocale()),
        ];
    }
}
