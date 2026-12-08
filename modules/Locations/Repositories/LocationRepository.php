<?php

namespace Modules\Locations\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Locations\Models\Location;

interface LocationRepository
{
    /**
     * Every location, ordered by position.
     *
     * @return Collection<int, Location>
     */
    public function all(): Collection;

    public function find(int $id): ?Location;

    /**
     * Finds the location and locks its row until the transaction ends; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Location;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Location;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Location $location, array $attributes): Location;

    public function delete(Location $location): void;

    public function hasChildren(Location $location): bool;

    /**
     * Position for a new last sibling under the parent (null = top level).
     */
    public function nextPosition(?int $parentId): int;

    /**
     * Ids of the locations under the parent, in order.
     *
     * @return list<int>
     */
    public function siblingIds(?int $parentId): array;

    /**
     * Gives each id the position of its place in the list.
     *
     * @param  list<int>  $ids
     */
    public function setPositions(array $ids): void;
}
