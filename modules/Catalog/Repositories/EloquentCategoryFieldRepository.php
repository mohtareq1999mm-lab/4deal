<?php

namespace Modules\Catalog\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;

class EloquentCategoryFieldRepository implements CategoryFieldRepository
{
    public function forCategory(int $categoryId): Collection
    {
        return CategoryField::with(['fieldType', 'options'])->where('category_id', $categoryId)->orderBy('position')->orderBy('id')->get();
    }

    public function all(): Collection
    {
        return CategoryField::with(['fieldType', 'options', 'category'])->orderBy('position')->orderBy('id')->get();
    }

    public function visibleInCategories(array $categoryIds): Collection
    {
        return CategoryField::whereIn('category_id', $categoryIds)->whereNull('hidden_at')->where('is_system', false)->orderBy('id')->get();
    }

    public function find(int $id): ?CategoryField
    {
        return CategoryField::find($id);
    }

    public function findForUpdate(int $id): ?CategoryField
    {
        return CategoryField::with('fieldType')->lockForUpdate()->find($id);
    }

    public function create(array $attributes): CategoryField
    {
        return CategoryField::create($attributes);
    }

    public function update(CategoryField $field, array $attributes): CategoryField
    {
        return $this->replaceAndSave($field, $attributes);
    }

    public function nextPosition(int $categoryId): int
    {
        $max = CategoryField::where('category_id', $categoryId)->lockForUpdate()->pluck('position')->max();

        return $max === null ? 0 : (int) $max + 1;
    }

    public function idsOf(int $categoryId): array
    {
        return CategoryField::where('category_id', $categoryId)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function setPositions(array $ids): void
    {
        foreach ($ids as $position => $id) {
            CategoryField::whereKey($id)->update(['position' => $position]);
        }
    }

    public function findOptionForUpdate(int $id): ?CategoryFieldOption
    {
        return CategoryFieldOption::query()->lockForUpdate()->find($id);
    }

    public function createOption(array $attributes): CategoryFieldOption
    {
        return CategoryFieldOption::create($attributes);
    }

    public function updateOption(CategoryFieldOption $option, array $attributes): CategoryFieldOption
    {
        return $this->replaceAndSave($option, $attributes);
    }

    public function nextOptionPosition(int $fieldId): int
    {
        $max = CategoryFieldOption::where('category_field_id', $fieldId)->lockForUpdate()->pluck('position')->max();

        return $max === null ? 0 : (int) $max + 1;
    }

    public function optionIdsOf(int $fieldId): array
    {
        return CategoryFieldOption::where('category_field_id', $fieldId)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function setOptionPositions(array $ids): void
    {
        foreach ($ids as $position => $id) {
            CategoryFieldOption::whereKey($id)->update(['position' => $position]);
        }
    }

    /**
     * Translatable fills merge by language; a replaced text must also drop the language that was left out.
     *
     * @template TModel of CategoryField|CategoryFieldOption
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function replaceAndSave(Model $model, array $attributes): Model
    {
        foreach ($model->translatable as $name) {
            if (array_key_exists($name, $attributes)) {
                $model->setTranslations($name, []);
            }
        }

        $model->fill($attributes)->save();

        return $model;
    }
}
