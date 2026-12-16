<?php

namespace Modules\Subscriptions\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Subscriptions\Models\Package;

interface PackageRepository
{
    /**
     * Every package, on sale or not, ordered by price then id.
     *
     * @return Collection<int, Package>
     */
    public function all(): Collection;

    /**
     * Packages on sale, ordered by price then id.
     *
     * @return Collection<int, Package>
     */
    public function onSale(): Collection;

    /**
     * @throws ModelNotFoundException
     */
    public function find(int $id): Package;

    /**
     * Finds the package and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Package;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Package;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Package $package, array $attributes): Package;
}
