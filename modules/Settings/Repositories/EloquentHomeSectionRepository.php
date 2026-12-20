<?php

namespace Modules\Settings\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\HomeSection;

class EloquentHomeSectionRepository implements HomeSectionRepository
{
    public function all(): Collection
    {
        return HomeSection::query()->with('mediaUpload')->orderBy('position')->orderBy('id')->get();
    }

    public function visibleAt(CarbonInterface $at): Collection
    {
        return HomeSection::query()->with('mediaUpload')->where('is_hidden', false)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at))
            ->orderBy('position')->orderBy('id')->get();
    }

    public function find(int $id): ?HomeSection
    {
        return HomeSection::query()->find($id);
    }

    public function findForUpdate(int $id): ?HomeSection
    {
        return HomeSection::query()->lockForUpdate()->find($id);
    }

    public function nextPosition(): int
    {
        return (int) HomeSection::query()->max('position') + 1;
    }

    public function typeExists(string $type): bool
    {
        return HomeSection::query()->where('type', $type)->exists();
    }

    public function create(array $attributes): HomeSection
    {
        return HomeSection::query()->create($attributes);
    }

    public function update(HomeSection $section, array $attributes): HomeSection
    {
        $section->update($attributes);

        return $section;
    }

    public function delete(HomeSection $section): void
    {
        $section->delete();
    }

    public function setOrder(array $ids): void
    {
        foreach ($ids as $index => $id) {
            HomeSection::query()->whereKey($id)->update(['position' => $index + 1]);
        }
    }
}
