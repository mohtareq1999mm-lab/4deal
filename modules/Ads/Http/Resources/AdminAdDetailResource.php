<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;

/**
 * One ad for the Admin: the approved version as its owner sees it, the owner, and what is waiting for review.
 * Load `category`, `fieldValues`, `media`, `openRevision` and `user` first.
 *
 * @property Ad $resource
 */
class AdminAdDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;
        $pending = $ad->status === AdStatus::Pending || $ad->openRevision !== null;

        return [
            ...(new OwnerAdResource($ad))->toArray($request),
            'owner' => ['id' => $ad->user_id, 'name' => $ad->user->name, 'email' => $ad->user->email],
            'review' => $pending ? ReviewQueueItemResource::diff($ad) : null,
        ];
    }
}
