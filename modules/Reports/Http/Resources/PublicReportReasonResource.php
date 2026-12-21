<?php

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\ReportReason;

/**
 * The public view of a report reason: its name in the request language (Arabic when English is missing).
 *
 * @property ReportReason $resource
 */
class PublicReportReasonResource extends JsonResource
{
    /**
     * @return array{id: int, name: string}
     */
    public function toArray(Request $request): array
    {
        $reason = $this->resource;

        return [
            'id' => $reason->id,
            'name' => $reason->getTranslation('name', app()->getLocale(), false) ?: $reason->getTranslation('name', 'ar', false),
        ];
    }
}
