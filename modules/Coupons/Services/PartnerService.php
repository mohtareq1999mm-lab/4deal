<?php

namespace Modules\Coupons\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Coupons\Models\Partner;
use Modules\Coupons\Repositories\PartnerRepository;

/**
 * The Admin side of partners (D11). Every write is audited in its transaction. A partner is never deleted, only hidden.
 */
class PartnerService
{
    private const AUDITED_FIELDS = ['name', 'contact_name', 'phone', 'email', 'note', 'is_hidden'];

    public function __construct(private PartnerRepository $partners, private AuditLogger $audit) {}

    /**
     * @return LengthAwarePaginator<int, Partner>
     */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->partners->paginate($perPage);
    }

    /**
     * @param  array{name: string, contact_name?: string|null, phone?: string|null, email?: string|null, note?: string|null}  $values
     */
    public function create(Admin $actor, array $values): Partner
    {
        return DB::transaction(function () use ($actor, $values): Partner {
            $partner = $this->partners->create($values + ['is_hidden' => false]);
            $this->audit->log('partner.created', $partner, new: $partner->only(self::AUDITED_FIELDS), actor: $actor);

            return $partner;
        });
    }

    /**
     * Replaces the partner's details: an optional field left out is cleared. Only the changed fields are audited.
     *
     * @param  array{name: string, contact_name?: string|null, phone?: string|null, email?: string|null, note?: string|null}  $values
     */
    public function update(Admin $actor, Partner $partner, array $values): Partner
    {
        $values += ['contact_name' => null, 'phone' => null, 'email' => null, 'note' => null];

        return DB::transaction(function () use ($actor, $partner, $values): Partner {
            $partner = $this->partners->findForUpdate($partner->id) ?? $partner;
            $before = $partner->only(self::AUDITED_FIELDS);
            $this->partners->update($partner, $values);
            $after = $partner->only(self::AUDITED_FIELDS);
            $changed = array_keys(array_filter($after, fn (mixed $value, string $field): bool => $value !== $before[$field], ARRAY_FILTER_USE_BOTH));

            if ($changed !== []) {
                $this->audit->log('partner.updated', $partner, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)), actor: $actor);
            }

            return $partner;
        });
    }

    /**
     * A hidden partner gets no new batches; its existing coupons keep working.
     */
    public function hide(Admin $actor, Partner $partner): Partner
    {
        return $this->setHidden($actor, $partner, true, 'partner.hidden');
    }

    public function show(Admin $actor, Partner $partner): Partner
    {
        return $this->setHidden($actor, $partner, false, 'partner.shown');
    }

    private function setHidden(Admin $actor, Partner $partner, bool $hidden, string $event): Partner
    {
        return DB::transaction(function () use ($actor, $partner, $hidden, $event): Partner {
            $partner = $this->partners->findForUpdate($partner->id) ?? $partner;

            if ($partner->is_hidden !== $hidden) {
                $this->partners->update($partner, ['is_hidden' => $hidden]);
                $this->audit->log($event, $partner, ['is_hidden' => ! $hidden], ['is_hidden' => $hidden], actor: $actor);
            }

            return $partner;
        });
    }
}
