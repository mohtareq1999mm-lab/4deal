<?php

namespace Modules\Subscriptions\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Subscriptions\Models\Package;

class EloquentPackageRepository implements PackageRepository
{
    public function all(): Collection
    {
        return Package::query()->orderBy('price')->orderBy('id')->get();
    }

    public function onSale(): Collection
    {
        return Package::query()->where('is_on_sale', true)->orderBy('price')->orderBy('id')->get();
    }

    public function find(int $id): Package
    {
        return Package::query()->findOrFail($id);
    }

    public function findForUpdate(int $id): ?Package
    {
        return Package::query()->lockForUpdate()->find($id);
    }

    public function create(array $attributes): Package
    {
        return Package::create($attributes);
    }

    public function update(Package $package, array $attributes): Package
    {
        if (isset($attributes['name'])) {
            // Translatable fills merge by language; an edit must also drop the English name that was left out.
            $package->setTranslations('name', []);
        }

        $package->fill($attributes)->save();

        return $package;
    }
}
