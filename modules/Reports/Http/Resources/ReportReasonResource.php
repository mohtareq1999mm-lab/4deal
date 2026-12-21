<?php

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\ReportReason;

/**
 * The Admin view of a report reason: both names, order and active flag.
 *
 * @property ReportReason $resource
 */
class ReportReasonResource extends JsonResource
{
    /**
     * @return array{id: int, name: array{ar: string|null, en: string|null}, position: int, is_active: bool}
     */
    public function toArray(Request $request): array
    {
        $reason = $this->resource;

        return [
            'id' => $reason->id,
            'name' => ['ar' => $reason->getTranslation('name', 'ar', false) ?: null, 'en' => $reason->getTranslation('name', 'en', false) ?: null],
            'position' => $reason->position,
            'is_active' => $reason->is_active,
        ];
    }
}
