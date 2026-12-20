<?php

namespace Modules\Ads\Services;

use App\Support\Search\SearchTextNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Services\CategoryTree;
use Modules\Locations\Services\LocationTree;

/**
 * Turns the visitor's `category`, `area` and `filters[field id]` into search-engine filter expressions (Epic 7 D7, D14, D20).
 * Every expression must hold, so filters combine. An ad with no value for a field never matches, because the
 * index holds no value for it. Anything a visitor may not filter on is a 422 on the offending key.
 */
class PublicAdFilters
{
    public function __construct(private CategoryTree $categories, private LocationTree $locations) {}

    /**
     * @param  array<array-key, mixed>  $filters  Field id to the value asked for.
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function expressions(?int $categoryId, ?int $areaId, array $filters): array
    {
        $expressions = [];

        if ($categoryId !== null) {
            $expressions[] = 'category_ids = '.$this->visibleCategory($categoryId);
        }

        if ($areaId !== null) {
            $areaId = $this->visibleLocation($areaId);
            $expressions[] = "(area_id = {$areaId} OR governorate_id = {$areaId})";
        }

        if ($filters !== []) {
            $fields = $this->filterableFields((int) $categoryId);

            foreach ($filters as $fieldId => $value) {
                $field = $fields[(int) $fieldId] ?? null;

                if ($field === null || (string) (int) $fieldId !== (string) $fieldId) {
                    $this->fail("filters.{$fieldId}");
                }

                $expressions = [...$expressions, ...$this->fieldExpressions($field, $value)];
            }
        }

        return $expressions;
    }

    private function visibleCategory(int $categoryId): int
    {
        $path = $this->categories->path($categoryId);
        $node = $path === null ? null : $path[array_key_last($path)];

        if ($node === null || $node['is_hidden'] || $node['is_hidden_by_parent']) {
            $this->fail('category');
        }

        return $categoryId;
    }

    private function visibleLocation(int $locationId): int
    {
        foreach ($this->locations->all() as $governorate) {
            if ($governorate['id'] === $locationId && ! $governorate['is_hidden']) {
                return $locationId;
            }

            foreach ($governorate['areas'] as $area) {
                if ($area['id'] === $locationId && ! $area['is_hidden'] && ! $governorate['is_hidden']) {
                    return $locationId;
                }
            }
        }

        $this->fail('area');
    }

    /**
     * The fields marked filterable on the category and its ancestors, visible. The Admin only lets number, choice and yes or no fields be marked filterable (TC-E2-03-03); a date field is filtered when it is marked, and any other type answers 422.
     *
     * @return array<int, array<string, mixed>>
     */
    private function filterableFields(int $categoryId): array
    {
        $own = $this->categories->ownFields();
        $fields = [];

        foreach ($this->categories->path($categoryId) ?? [] as $node) {
            foreach ($own[$node['id']] ?? [] as $field) {
                if ($field['is_filterable'] && ! $field['is_hidden'] && ! $field['is_system']) {
                    $fields[$field['id']] = $field;
                }
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    private function fieldExpressions(array $field, mixed $value): array
    {
        $attribute = "fields.{$field['id']}";
        $key = "filters.{$field['id']}";

        return match ($field['field_type']) {
            'number' => $this->range($attribute, $key, $value, fn (mixed $bound): string => $this->number($bound, $key)),
            'date' => $this->range($attribute, $key, $value, fn (mixed $bound): string => (string) $this->date($bound, $key)),
            'single_choice', 'multi_choice' => ["{$attribute} IN [".implode(', ', $this->optionIds($field, $value, $key)).']'],
            'boolean' => ["{$attribute} = ".($this->yesNo($value, $key) ? 'true' : 'false')],
            default => $this->fail($key),
        };
    }

    /**
     * @param  callable(mixed): string  $parse
     * @return list<string>
     */
    private function range(string $attribute, string $key, mixed $value, callable $parse): array
    {
        if (! is_array($value) || $value === [] || array_diff(array_keys($value), ['min', 'max']) !== []) {
            $this->fail($key);
        }

        $expressions = [];

        foreach (['min' => '>=', 'max' => '<='] as $bound => $operator) {
            if (array_key_exists($bound, $value)) {
                $expressions[] = "{$attribute} {$operator} ".$parse($value[$bound]);
            }
        }

        return $expressions;
    }

    private function number(mixed $value, string $key): string
    {
        $text = is_scalar($value) ? SearchTextNormalizer::normalize(trim((string) $value)) : '';

        return preg_match('/^-?\d{1,15}(\.\d{1,6})?$/', $text) === 1 ? $text : $this->fail($key);
    }

    private function date(mixed $value, string $key): int
    {
        $text = is_scalar($value) ? SearchTextNormalizer::normalize(trim((string) $value)) : '';
        $date = Carbon::hasFormat($text, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $text) : null;

        return $date !== null && $date->format('Y-m-d') === $text ? $date->timestamp : $this->fail($key);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<int>
     */
    private function optionIds(array $field, mixed $value, string $key): array
    {
        $allowed = array_column(array_filter($field['options'], fn (array $option): bool => ! $option['is_hidden']), 'id');
        $ids = [];

        foreach (is_array($value) ? $value : [$value] as $id) {
            if (! is_scalar($id) || ! ctype_digit((string) $id) || ! in_array((int) $id, $allowed, true)) {
                $this->fail($key);
            }

            $ids[] = (int) $id;
        }

        return $ids === [] ? $this->fail($key) : $ids;
    }

    private function yesNo(mixed $value, string $key): bool
    {
        return is_scalar($value) ? (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $this->fail($key)) : $this->fail($key);
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages([$key => [__('validation.in', ['attribute' => $key])]]);
    }
}
