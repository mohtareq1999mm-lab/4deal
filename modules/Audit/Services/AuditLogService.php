<?php

namespace Modules\Audit\Services;

use App\Support\Time\BusinessTime;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Audit\Models\AuditEntry;
use Modules\Audit\Repositories\AuditEntryRepository;

/**
 * Reads the audit log. The from and to dates are Cairo calendar days and become UTC bounds here.
 */
class AuditLogService
{
    public function __construct(private AuditEntryRepository $entries, private BusinessTime $time) {}

    /**
     * @param  array<string, mixed>  $filters  Validated request filters.
     * @return LengthAwarePaginator<int, AuditEntry>
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->entries->paginate([
            'actor' => $filters['actor'] ?? null,
            'action' => $filters['action'] ?? null,
            'target_type' => $filters['target_type'] ?? null,
            'target_id' => $filters['target_id'] ?? null,
            'from' => isset($filters['from']) ? $this->time->fromCairoDate($filters['from'])[0]->utc() : null,
            'to' => isset($filters['to']) ? $this->time->fromCairoDate($filters['to'])[1]->utc() : null,
        ], $perPage);
    }
}
