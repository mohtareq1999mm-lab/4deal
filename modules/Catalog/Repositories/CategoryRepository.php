<?php

namespace Modules\Catalog\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Catalog\Models\Category;

interface CategoryRepository
{
    /**
     * Every category, ordered by position.
     *
     * @return Collection<int, Category>
     */
    public function all(): Collection;

    public function find(int $id): ?Category;

    /**
     * Reads the row with a lock; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?Category;

    /**
     * Takes the one tree-level lock that serialises moves; call it first inside a transaction.
     */
    public function lockTree(): void;

    /**
     * Ids of the categories whose parent is any of the given ids.
     *
     * @param  list<int>  $parentIds
     * @return list<int>
     */
    public function childIds(array $parentIds): array;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Category;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Category $category, array $attributes): Category;

    /**
     * Position for a new last sibling under the parent (null = top level).
     */
    public function nextPosition(?int $parentId): int;

    /**
     * Ids of the categories under the parent, in order.
     *
     * @return list<int>
     */
    public function siblingIds(?int $parentId): array;

    /**
     * True when any ancestor of the category is hidden.
     */
    public function hasHiddenAncestor(Category $category): bool;

    /**
     * True when the category or any ancestor is restricted (the flag covers the subtree).
     */
    public function isRestricted(Category $category): bool;

    /**
     * True when the category or any ancestor is one of `$categoryIds` (an unlock covers its subtree).
     *
     * @param  list<int>  $categoryIds
     */
    public function isInSubtreeOf(Category $category, array $categoryIds): bool;

    public function hasChildren(Category $category): bool;

    public function delete(Category $category): void;

    /**
     * Gives each id the position of its place in the list.
     *
     * @param  list<int>  $ids
     */
    public function setPositions(array $ids): void;
}
