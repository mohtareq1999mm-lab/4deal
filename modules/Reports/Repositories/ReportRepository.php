<?php

namespace Modules\Reports\Repositories;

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
}
