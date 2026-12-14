<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Models\AdMoveBatch;

/**
 * A batch move (E3-07 frontend contract). Load `targetCategory` first.
 *
 * @property AdMoveBatch $resource
 */
class AdMoveBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $batch = $this->resource;
        $language = app()->getLocale();

        return [
            'id' => $batch->id,
            'status' => $batch->status,
            'target_category' => ['id' => $batch->target_category_id, 'name' => $batch->targetCategory->getTranslation('name', $language) ?: $batch->targetCategory->getTranslation('name', 'ar')],
            'total' => $batch->total,
            'moved' => $batch->moved,
            'failed' => $batch->failures ?? [],
        ];
    }
}
