<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Models\Ad;

/**
 * The short ad an Admin queue item points to (Epic 9 D15, D19): `id`, `title`, `status`, and `deleted` for a soft-deleted ad.
 *
 * @property Ad $resource
 */
class AdminAdBriefResource extends JsonResource
{
    /**
     * @return array{id: int, title: string, status: string, deleted: bool}
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;

        return ['id' => $ad->id, 'title' => $ad->title, 'status' => $ad->status->value, 'deleted' => $ad->trashed()];
    }
}
