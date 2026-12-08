<?php

namespace Modules\Locations\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Locations\Models\Location;

class EloquentLocationRepository implements LocationRepository
{
    public function all(): Collection
    {
        return Location::query()->orderBy('position')->orderBy('id')->get();
    }

    public function find(int $id): ?Location
    {
        return Location::find($id);
    }

    public function findForUpdate(int $id): ?Location
    {
        return Location::query()->lockForUpdate()->find($id);
    }

    public function create(array $attributes): Location
    {
        return Location::create($attributes);
    }

    public function update(Location $location, array $attributes): Location
    {
        if (isset($attributes['name'])) {
            // Translatable fills merge by language; a rename must also drop the English name that was left out.
            $location->setTranslations('name', []);
        }

        $location->fill($attributes)->save();

        return $location;
    }

    public function delete(Location $location): void
    {
        $location->delete();
    }

    public function hasChildren(Location $location): bool
    {
        return Location::where('parent_id', $location->id)->exists();
    }

    public function nextPosition(?int $parentId): int
    {
        $max = Location::where('parent_id', $parentId)->lockForUpdate()->pluck('position')->max();

        return $max === null ? 0 : (int) $max + 1;
    }

    public function siblingIds(?int $parentId): array
    {
        return Location::where('parent_id', $parentId)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function setPositions(array $ids): void
    {
        foreach ($ids as $position => $id) {
            Location::whereKey($id)->update(['position' => $position]);
        }
    }
}
