<?php

namespace Modules\Reports\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Reports\Models\Report;
use Modules\Reports\Models\ReportReason;

interface ReportRepository
{
    /**
     * Every reason, inactive ones included, in order (D16).
     *
     * @return Collection<int, ReportReason>
     */
    public function allReasons(): Collection;

    /**
     * The reasons a user may pick, in order (D16).
     *
     * @return Collection<int, ReportReason>
     */
    public function activeReasons(): Collection;

    public function findReasonForUpdate(int $reasonId): ?ReportReason;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createReason(array $attributes): ReportReason;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateReason(ReportReason $reason, array $attributes): ReportReason;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Report;

    /**
     * Open reports first, then oldest first (D19).
     *
     * @param  array{status?: string, report_reason_id?: int, ad_id?: int}  $filters
     * @return LengthAwarePaginator<int, Report>
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator;

    public function findForAdmin(int $reportId): ?Report;

    public function findForUpdate(int $reportId): ?Report;

    /**
     * Every open report of the ad, locked, in id order.
     *
     * @return Collection<int, Report>
     */
    public function openForAdForUpdate(int $adId): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Report $report, array $attributes): Report;
}
