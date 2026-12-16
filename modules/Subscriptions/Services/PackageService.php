<?php

namespace Modules\Subscriptions\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Repositories\PackageRepository;

/**
 * The Admin side of packages. Every write is audited in its transaction. A package is never deleted, only stopped;
 * running subscriptions copy their values at grant, so none of this touches them.
 */
class PackageService
{
    public function __construct(private PackageRepository $packages, private AuditLogger $audit) {}

    /**
     * @return Collection<int, Package>
     */
    public function all(): Collection
    {
        return $this->packages->all();
    }

    /**
     * @return Collection<int, Package>
     */
    public function onSale(): Collection
    {
        return $this->packages->onSale();
    }

    /**
     * @param  array<string, mixed>  $values  Validated package fields (a missing right or limit means off or none); `name` carries `ar` and optional `en`.
     */
    public function create(Admin $actor, array $values): Package
    {
        $values = $this->clean($values) + ['is_on_sale' => true];

        return DB::transaction(function () use ($actor, $values): Package {
            $package = $this->packages->create($values);
            $this->audit->log('package.created', $package, new: $this->snapshot($package), actor: $actor);

            return $package;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(Admin $actor, Package $package, array $values): Package
    {
        $values = $this->clean($values);

        return DB::transaction(function () use ($actor, $package, $values): Package {
            $package = $this->packages->findForUpdate($package->id) ?? $package;
            $before = $this->snapshot($package);
            $this->packages->update($package, $values);
            $after = $this->snapshot($package);
            $changed = array_keys(array_filter($after, fn (mixed $value, string $field): bool => $value != $before[$field], ARRAY_FILTER_USE_BOTH));
            $this->audit->log('package.updated', $package, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)), actor: $actor);

            return $package;
        });
    }

    public function stopSelling(Admin $actor, Package $package): Package
    {
        return $this->setOnSale($actor, $package, false, 'package.stopped');
    }

    public function putOnSale(Admin $actor, Package $package): Package
    {
        return $this->setOnSale($actor, $package, true, 'package.put_on_sale');
    }

    private function setOnSale(Admin $actor, Package $package, bool $onSale, string $event): Package
    {
        return DB::transaction(function () use ($actor, $package, $onSale, $event): Package {
            $package = $this->packages->findForUpdate($package->id) ?? $package;

            if ($package->is_on_sale !== $onSale) {
                $this->packages->update($package, ['is_on_sale' => $onSale]);
                $this->audit->log($event, $package, ['is_on_sale' => ! $onSale], ['is_on_sale' => $onSale], actor: $actor);
            }

            return $package;
        });
    }

    /**
     * Only the Arabic and English names are kept; ids and limits are normalised so equal input stores equal JSON.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        if (isset($values['name'])) {
            $values['name'] = array_filter(['ar' => $values['name']['ar'], 'en' => $values['name']['en'] ?? null], fn (mixed $text): bool => $text !== null && $text !== '');
        }

        if (isset($values['unlocked_category_ids'])) {
            $values['unlocked_category_ids'] = array_values(array_unique(array_map('intval', $values['unlocked_category_ids'])));
            sort($values['unlocked_category_ids']);
        }

        return $values + ['home_page_slots' => 0, 'top_of_category' => false, 'related_ads' => false, 'unlocked_category_ids' => [], 'max_images_per_ad' => null, 'max_videos_per_ad' => null, 'ad_limits' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Package $package): array
    {
        return ['name' => $package->getTranslations('name')] + $package->only([
            'price', 'ads_count', 'period_days', 'is_on_sale', 'home_page_slots', 'top_of_category', 'related_ads',
            'unlocked_category_ids', 'max_images_per_ad', 'max_videos_per_ad', 'ad_limits',
        ]);
    }
}
