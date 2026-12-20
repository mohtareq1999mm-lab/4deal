<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A leaf category's queue for the Admin (the array of AdQueueControlService::view()).
 *
 * @property array<string, mixed> $resource
 */
class AdQueueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $queue = $this->resource;

        return [
            'category_id' => $queue['category_id'],
            'pinned' => $queue['pinned']->map(fn ($ad): array => ['id' => $ad->id, 'title' => $ad->title, 'pin_position' => $ad->queue_pin_position])->all(),
            'queue' => $queue['queue']->map(fn ($ad): array => ['id' => $ad->id, 'title' => $ad->title])->all(),
            'turn_started_at' => $queue['turn_started_at']?->toIso8601String(),
            'turn_ends_at' => $queue['turn_ends_at']?->toIso8601String(),
            'turn_hours' => $queue['turn_hours'],
            'turn_hours_setting' => 'top_of_category_hours',
        ];
    }
}
