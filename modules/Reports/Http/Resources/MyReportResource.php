<?php

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\Report;

/**
 * The reporter's view of their report: no handling details.
 *
 * @property Report $resource
 */
class MyReportResource extends JsonResource
{
    /**
     * @return array{id: int, ad_id: int, reason_id: int, note: string|null, status: string, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource;

        return [
            'id' => $report->id,
            'ad_id' => $report->ad_id,
            'reason_id' => $report->report_reason_id,
            'note' => $report->note,
            'status' => $report->status->value,
            'created_at' => $report->created_at->toIso8601String(),
        ];
    }
}
