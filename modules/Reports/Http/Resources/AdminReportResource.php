<?php

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\Report;

/**
 * A report as the Admin sees it in the queue (Epic 9 D19). Load `ad` (with trashed), `user`, `reason` and `handledBy` first.
 *
 * @property Report $resource
 */
class AdminReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource;
        $ad = $report->ad;
        $admin = $report->handledBy;

        return [
            'id' => $report->id,
            'ad' => ['id' => $ad->id, 'title' => $ad->title, 'status' => $ad->status->value, 'deleted' => $ad->trashed()],
            'reason' => ['id' => $report->report_reason_id, 'name' => $report->reason->getTranslations('name')],
            'note' => $report->note,
            'reporter' => ['id' => $report->user_id, 'name' => $report->user->name],
            'status' => $report->status->value,
            'outcome' => $report->outcome?->value,
            'handled_by' => $admin === null ? null : ['id' => $admin->id, 'name' => $admin->name],
            'admin_note' => $report->admin_note,
            'handled_at' => $report->handled_at?->toIso8601String(),
            'created_at' => $report->created_at->toIso8601String(),
            'updated_at' => $report->updated_at->toIso8601String(),
        ];
    }
}
