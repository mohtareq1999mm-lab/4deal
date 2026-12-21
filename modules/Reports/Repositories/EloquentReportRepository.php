<?php

namespace Modules\Reports\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Reports\Enums\ReportStatus;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\ReportReason;

class EloquentReportRepository implements ReportRepository
{
    /** What the Admin queue shows of each report (D19). */
    private const ADMIN_RELATIONS = ['ad', 'user', 'reason', 'handledBy'];

    public function allReasons(): Collection
    {
        return ReportReason::query()->orderBy('position')->orderBy('id')->get();
    }

    public function activeReasons(): Collection
    {
        return ReportReason::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get();
    }

    public function findReasonForUpdate(int $reasonId): ?ReportReason
    {
        return ReportReason::query()->lockForUpdate()->find($reasonId);
    }

    public function createReason(array $attributes): ReportReason
    {
        return ReportReason::query()->create($attributes);
    }

    public function updateReason(ReportReason $reason, array $attributes): ReportReason
    {
        $reason->fill($attributes)->save();

        return $reason;
    }

    public function create(array $attributes): Report
    {
        return Report::query()->create($attributes);
    }

    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return Report::query()
            ->with(self::ADMIN_RELATIONS)
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['report_reason_id'] ?? null, fn ($query, int $reasonId) => $query->where('report_reason_id', $reasonId))
            ->when($filters['ad_id'] ?? null, fn ($query, int $adId) => $query->where('ad_id', $adId))
            ->orderByDesc('open_key') // 1 while open, null once handled: open reports come first.
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function findForAdmin(int $reportId): ?Report
    {
        return Report::query()->with(self::ADMIN_RELATIONS)->find($reportId);
    }

    public function findForUpdate(int $reportId): ?Report
    {
        return Report::query()->lockForUpdate()->find($reportId);
    }

    public function openForAdForUpdate(int $adId): Collection
    {
        return Report::query()->where('ad_id', $adId)->where('status', ReportStatus::Open->value)->orderBy('id')->lockForUpdate()->get();
    }

    public function update(Report $report, array $attributes): Report
    {
        $report->fill($attributes)->save();

        return $report;
    }
}
