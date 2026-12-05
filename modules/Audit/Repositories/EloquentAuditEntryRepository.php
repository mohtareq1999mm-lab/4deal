<?php

namespace Modules\Audit\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Audit\Models\AuditEntry;

class EloquentAuditEntryRepository implements AuditEntryRepository
{
    public function save(AuditEntry $entry): AuditEntry
    {
        $entry->save();

        return $entry;
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return AuditEntry::query()
            ->when($filters['actor'] ?? null, fn ($q, $actor) => $q->where('actor_id', $actor))
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('event', $action))
            ->when($filters['target_type'] ?? null, fn ($q, $type) => $q->where('subject_type', $type))
            ->when($filters['target_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to))
            ->latest('id')
            ->paginate($perPage);
    }
}
