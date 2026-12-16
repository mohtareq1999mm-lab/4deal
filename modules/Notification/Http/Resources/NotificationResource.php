<?php

namespace Modules\Notification\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Notification\Services\NotificationTextRenderer;

/**
 * @property DatabaseNotification $resource
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->getAttribute('data');
        $data['message'] = app(NotificationTextRenderer::class)->render($data, $request->user()->locale ?? 'ar');

        return ['data' => $data] + $this->resource->only(['id', 'type', 'read_at', 'created_at']);
    }
}
