<?php

namespace Modules\Reports\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\ReportReason;

class EloquentReportRepository implements ReportRepository
{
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
}
