<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Models\Package;

/**
 * What the Admin confirms before a gift: the user, the package and the dates.
 *
 * @property array{user: User, package: Package, start_date: string, end_date: string} $resource
 */
class GiftPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['user' => $user, 'package' => $package] = $this->resource;

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'package' => ['id' => $package->id, 'name' => ['ar' => $package->getTranslation('name', 'ar', false) ?: null, 'en' => $package->getTranslation('name', 'en', false) ?: null], 'ads_count' => $package->ads_count, 'period_days' => $package->period_days],
            'start_date' => $this->resource['start_date'],
            'end_date' => $this->resource['end_date'],
        ];
    }
}
