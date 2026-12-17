<?php

namespace Modules\Coupons\Services;

use App\Support\Time\BusinessTime;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Repositories\CouponBatchRepository;
use Modules\Coupons\Repositories\CouponRepository;
use Modules\Coupons\Support\CouponCodeGenerator;

/**
 * The Admin side of coupon batches and their coupons (D4, D10, D16, D18). Every write is audited in its transaction.
 * A batch or a coupon is never deleted, only disabled.
 */
class CouponBatchService
{
    private const AUDITED_FIELDS = ['partner_id', 'name', 'quantity', 'prefix', 'digits', 'discount_type', 'discount_value', 'uses_per_coupon', 'package_ids'];

    public function __construct(
        private CouponBatchRepository $batches,
        private CouponRepository $coupons,
        private CouponCodeGenerator $generator,
        private BusinessTime $time,
        private AuditLogger $audit,
    ) {}

    /**
     * @return LengthAwarePaginator<int, CouponBatch>
     */
    public function paginate(int $perPage, ?int $partnerId): LengthAwarePaginator
    {
        $page = $this->batches->paginate($perPage, $partnerId);
        $this->attachCounts($page->items());

        return $page;
    }

    public function withCounts(CouponBatch $batch): CouponBatch
    {
        $this->attachCounts([$batch]);

        return $batch;
    }

    /**
     * Makes the batch and all its coupons in one transaction: all or none. A code that already exists, or repeats in
     * this batch, is made again. shortcut: two Admins racing for the same new code hit the unique index and one of them
     * gets a 500; retry the request, a collision is about 1 in 100,000 at 6 digits.
     *
     * @param  array{partner_id: int, name: string, quantity: int, prefix: string, digits: int, discount_type: string, discount_value: int, starts_at: string, ends_at: string, uses_per_coupon: int, package_ids: list<int>}  $values
     */
    public function create(Admin $actor, array $values): CouponBatch
    {
        return DB::transaction(function () use ($actor, $values): CouponBatch {
            $batch = $this->batches->create(array_intersect_key($values, array_flip(self::AUDITED_FIELDS)) + [
                'starts_at' => $this->time->fromCairoDate($values['starts_at'])[0]->utc(),
                'ends_at' => $this->time->fromCairoDate($values['ends_at'])[1]->utc(),
                'is_disabled' => false,
            ]);

            $this->coupons->insertForBatch($batch, $this->uniqueCodes($values['prefix'], $values['digits'], $values['quantity']));
            $this->audit->log('coupon_batch.created', $batch, new: array_intersect_key($values, array_flip(self::AUDITED_FIELDS)) + ['starts_at' => $values['starts_at'], 'ends_at' => $values['ends_at']], actor: $actor);

            return $this->withCounts($batch);
        });
    }

    /**
     * Only the name and the end date change (D10). Only the changed fields are audited.
     *
     * @param  array{name?: string, ends_at?: string}  $values
     */
    public function update(Admin $actor, CouponBatch $batch, array $values): CouponBatch
    {
        return DB::transaction(function () use ($actor, $batch, $values): CouponBatch {
            $batch = $this->batches->findForUpdate($batch->id) ?? $batch;
            $old = $new = [];

            if (isset($values['name']) && $values['name'] !== $batch->name) {
                $old['name'] = $batch->name;
                $new['name'] = $values['name'];
            }

            if (isset($values['ends_at']) && $values['ends_at'] !== $this->time->local($batch->ends_at)->format('Y-m-d')) {
                $old['ends_at'] = $this->time->local($batch->ends_at)->format('Y-m-d');
                $new['ends_at'] = $values['ends_at'];
            }

            if ($new !== []) {
                $this->batches->update($batch, array_filter([
                    'name' => $new['name'] ?? null,
                    'ends_at' => isset($new['ends_at']) ? $this->time->fromCairoDate($new['ends_at'])[1]->utc() : null,
                ]));
                $this->audit->log('coupon_batch.updated', $batch, $old, $new, actor: $actor);
            }

            return $this->withCounts($batch);
        });
    }

    /**
     * No new uses; reserved and used uses stay (D10). Disabling a disabled batch changes and audits nothing.
     */
    public function disable(Admin $actor, CouponBatch $batch): CouponBatch
    {
        return DB::transaction(function () use ($actor, $batch): CouponBatch {
            $batch = $this->batches->findForUpdate($batch->id) ?? $batch;

            if (! $batch->is_disabled) {
                $this->batches->update($batch, ['is_disabled' => true]);
                $this->audit->log('coupon_batch.disabled', $batch, ['is_disabled' => false], ['is_disabled' => true], actor: $actor);
            }

            return $this->withCounts($batch);
        });
    }

    public function disableCoupon(Admin $actor, Coupon $coupon): Coupon
    {
        return DB::transaction(function () use ($actor, $coupon): Coupon {
            $coupon = $this->coupons->findForUpdate($coupon->id) ?? $coupon;

            if (! $coupon->is_disabled) {
                $this->coupons->disable($coupon);
                $this->audit->log('coupon.disabled', $coupon, ['is_disabled' => false], ['is_disabled' => true], actor: $actor);
            }

            return $coupon->loadMissing('batch');
        });
    }

    /**
     * The CSV rows (code, status) of every coupon, streamed. The download is audited before it starts (D16).
     *
     * @return LazyCollection<int, array{0: string, 1: string}>
     */
    public function exportCodes(Admin $actor, CouponBatch $batch): LazyCollection
    {
        $this->audit->log('coupon_batch.exported', $batch, actor: $actor);

        return $this->coupons->streamForBatch($batch)->map(fn (Coupon $coupon): array => [$coupon->code, $coupon->status()->value]);
    }

    /**
     * @return list<string>
     */
    private function uniqueCodes(string $prefix, int $digits, int $quantity): array
    {
        $codes = [];

        while (count($codes) < $quantity) {
            $fresh = [];
            for ($i = count($codes); $i < $quantity; $i++) {
                $code = $this->generator->make($prefix, $digits);
                if (! isset($codes[$code])) {
                    $fresh[$code] = true;
                }
            }

            foreach ($this->coupons->existingCodes(array_map('strval', array_keys($fresh))) as $taken) {
                unset($fresh[$taken]);
            }

            $codes += $fresh;
        }

        return array_map('strval', array_keys($codes));
    }

    /**
     * @param  iterable<CouponBatch>  $batches
     */
    private function attachCounts(iterable $batches): void
    {
        $ids = array_map(fn (CouponBatch $batch): int => $batch->id, [...$batches]);
        $counts = $this->coupons->countsByStatus('batch', $ids);

        foreach ($batches as $batch) {
            $batch->coupon_counts = $counts[$batch->id] ?? ['unused' => 0, 'reserved' => 0, 'used' => 0, 'expired' => 0, 'disabled' => 0];
        }
    }
}
