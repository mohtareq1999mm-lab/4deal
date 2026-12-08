<?php

namespace Modules\Catalog\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;

interface CategoryFieldRepository
{
    /**
     * The category's own fields, hidden ones included, with their type and options, in order.
     *
     * @return Collection<int, CategoryField>
     */
    public function forCategory(int $categoryId): Collection;

    /**
     * Every field of every category, hidden ones included, with type, category and options, by position (feeds the cached form map).
     *
     * @return Collection<int, CategoryField>
     */
    public function all(): Collection;

    /**
     * Visible, non-system fields of the given categories (the ones that count for label clashes).
     *
     * @param  list<int>  $categoryIds
     * @return Collection<int, CategoryField>
     */
    public function visibleInCategories(array $categoryIds): Collection;

    public function find(int $id): ?CategoryField;

    /**
     * Reads the row with a lock; call it inside a transaction.
     */
    public function findForUpdate(int $id): ?CategoryField;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): CategoryField;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CategoryField $field, array $attributes): CategoryField;

    /**
     * Position for a new last field of the category.
     */
    public function nextPosition(int $categoryId): int;

    /**
     * Ids of the category's own fields in order, rows locked.
     *
     * @return list<int>
     */
    public function idsOf(int $categoryId): array;

    /**
     * Gives each id the position of its place in the list.
     *
     * @param  list<int>  $ids
     */
    public function setPositions(array $ids): void;

    public function findOptionForUpdate(int $id): ?CategoryFieldOption;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createOption(array $attributes): CategoryFieldOption;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateOption(CategoryFieldOption $option, array $attributes): CategoryFieldOption;

    public function nextOptionPosition(int $fieldId): int;

    /**
     * Ids of the field's options in order, rows locked.
     *
     * @return list<int>
     */
    public function optionIdsOf(int $fieldId): array;

    /**
     * @param  list<int>  $ids
     */
    public function setOptionPositions(array $ids): void;
}
