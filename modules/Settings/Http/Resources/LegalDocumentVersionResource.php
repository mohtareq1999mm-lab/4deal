<?php

namespace Modules\Settings\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Settings\Models\LegalDocumentVersion;

/**
 * @property LegalDocumentVersion $resource
 */
class LegalDocumentVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->resource->number,
            'status' => $this->resource->status,
            'content' => ['ar' => $this->resource->getTranslation('content', 'ar'), 'en' => $this->resource->getTranslation('content', 'en')],
            'published_at' => $this->resource->published_at,
        ];
    }
}
