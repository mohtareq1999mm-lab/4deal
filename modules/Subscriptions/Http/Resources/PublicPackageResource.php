<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Models\Package;

/**
 * The public view of a package: name in the request language (Arabic when English is missing).
 *
 * @property Package $resource
 */
class PublicPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $package = $this->resource;

        return [
            'id' => $package->id,
            'name' => $package->getTranslation('name', app()->getLocale(), false) ?: $package->getTranslation('name', 'ar', false),
            'price' => $package->price,
            'ads_count' => $package->ads_count,
            'period_days' => $package->period_days,
        ] + PackageResource::rights($package);
    }
}
