<?php

namespace Modules\Reports\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Reports\Models\ReportReason;
use Modules\Reports\Repositories\ReportRepository;

/**
 * The Admin-managed list of report reasons (Epic 9 D16). A reason is never deleted, only deactivated; every create and
 * change is audited with old and new values.
 */
class ReportReasonService
{
    public function __construct(private ReportRepository $reports, private AuditLogger $audit) {}

    /**
     * @return Collection<int, ReportReason>
     */
    public function all(): Collection
    {
        return $this->reports->allReasons();
    }

    /**
     * @return Collection<int, ReportReason>
     */
    public function active(): Collection
    {
        return $this->reports->activeReasons();
    }

    /**
     * @param  array{name: array{ar: string, en: string}, position: int, is_active?: bool}  $values
     */
    public function create(Admin $actor, array $values): ReportReason
    {
        $values += ['is_active' => true];

        return DB::transaction(function () use ($actor, $values): ReportReason {
            $reason = $this->reports->createReason($values);
            $this->audit->log('report_reason.created', $reason, new: $this->snapshot($reason), actor: $actor);

            return $reason;
        });
    }

    /**
     * Replaces names, order and the active flag. Only the changed fields are audited.
     *
     * @param  array{name: array{ar: string, en: string}, position: int, is_active?: bool}  $values
     */
    public function update(Admin $actor, ReportReason $reason, array $values): ReportReason
    {
        return DB::transaction(function () use ($actor, $reason, $values): ReportReason {
            $reason = $this->reports->findReasonForUpdate($reason->id) ?? $reason;
            $before = $this->snapshot($reason);
            $this->reports->updateReason($reason, $values);
            $after = $this->snapshot($reason);
            $changed = array_keys(array_filter($after, fn (mixed $value, string $field): bool => $value != $before[$field], ARRAY_FILTER_USE_BOTH));

            if ($changed !== []) {
                $this->audit->log('report_reason.updated', $reason, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)), actor: $actor);
            }

            return $reason;
        });
    }

    /**
     * @return array{name: array<string, string>, position: int, is_active: bool}
     */
    private function snapshot(ReportReason $reason): array
    {
        return ['name' => $reason->getTranslations('name'), 'position' => $reason->position, 'is_active' => $reason->is_active];
    }
}
