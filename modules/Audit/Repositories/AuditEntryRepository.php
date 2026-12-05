<?php

namespace Modules\Audit\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Audit\Models\AuditEntry;

interface AuditEntryRepository
{
    public function save(AuditEntry $entry): AuditEntry;

    /**
     * Newest first. Every filter is optional.
     *
     * @param  array{actor?: int|null, action?: string|null, target_type?: string|null, target_id?: int|null, from?: CarbonInterface|null, to?: CarbonInterface|null}  $filters
     * @return LengthAwarePaginator<int, AuditEntry>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;
}
