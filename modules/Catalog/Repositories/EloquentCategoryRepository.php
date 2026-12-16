<?php

namespace Modules\Catalog\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Catalog\Models\Category;

class EloquentCategoryRepository implements CategoryRepository
{
    public function all(): Collection
    {
        return Category::query()->orderBy('position')->orderBy('id')->get();
    }

    public function find(int $id): ?Category
    {
        return Category::find($id);
    }

    public function findForUpdate(int $id): ?Category
    {
        return Category::query()->lockForUpdate()->find($id);
    }

    public function lockTree(): void
    {
        Category::query()->orderBy('id')->lockForUpdate()->value('id');
    }

    public function childIds(array $parentIds): array
    {
        return Category::whereIn('parent_id', $parentIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function create(array $attributes): Category
    {
        return Category::create($attributes);
    }

    public function update(Category $category, array $attributes): Category
    {
        if (isset($attributes['name'])) {
            // Translatable fills merge by language; a rename must also drop the English name that was left out.
            $category->setTranslations('name', []);
        }

        $category->fill($attributes)->save();

        return $category;
    }

    public function nextPosition(?int $parentId): int
    {
        $max = Category::where('parent_id', $parentId)->lockForUpdate()->pluck('position')->max();

        return $max === null ? 0 : (int) $max + 1;
    }

    public function siblingIds(?int $parentId): array
    {
        return Category::where('parent_id', $parentId)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function hasHiddenAncestor(Category $category): bool
    {
        $parentId = $category->parent_id;

        while ($parentId !== null && ($parent = Category::find($parentId)) !== null) {
            if ($parent->hidden_at !== null) {
                return true;
            }

            $parentId = $parent->parent_id;
        }

        return false;
    }

    public function isRestricted(Category $category): bool
    {
        $next = $category;

        while ($next !== null) {
            if ($next->restricted) {
                return true;
            }

            $next = $next->parent_id === null ? null : Category::find($next->parent_id);
        }

        return false;
    }

    public function isInSubtreeOf(Category $category, array $categoryIds): bool
    {
        $next = $category;

        while ($next !== null) {
            if (in_array($next->id, $categoryIds, true)) {
                return true;
            }

            $next = $next->parent_id === null ? null : Category::find($next->parent_id);
        }

        return false;
    }

    public function hasChildren(Category $category): bool
    {
        return Category::where('parent_id', $category->id)->exists();
    }

    public function delete(Category $category): void
    {
        $category->delete();
    }

    public function setPositions(array $ids): void
    {
        foreach ($ids as $position => $id) {
            Category::whereKey($id)->update(['position' => $position]);
        }
    }
}
