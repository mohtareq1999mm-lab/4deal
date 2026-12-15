<?php

namespace Modules\Catalog\Services;

use InvalidArgumentException;
use Modules\Catalog\FieldTypes\FieldType;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Models\Category;

/**
 * What Epic 3 calls to validate the field values of an ad (E2-06, E2-02, ADR 0011). Values are keyed by category field
 * id, so a rename never touches them. Only the visible fields of the category's merged form are validated; the values of
 * hidden fields and of fields no longer inherited after a move are neither validated nor refused (Epic 3 keeps them and
 * does not show them). Required is judged here, at validation time, and nothing here reads or writes stored ads.
 */
class CategoryFieldValidator
{
    public function __construct(private CategoryTree $tree, private FieldTypeRegistry $registry, private MediaRules $media) {}

    /**
     * Rules for `values.{field_id}` (and `values.{field_id}.*` for lists) of every visible field. Optional fields are
     * `nullable`, required ones `required`. A field whose stored type has no class is skipped and reported. `$caps` are the
     * media counts of a paid ad (`MediaRules::withCap`).
     *
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @return array<string, list<mixed>>
     */
    public function rules(Category $category, ?array $caps = null): array
    {
        $rules = [];

        foreach ($this->visibleFields($category) as ['field' => $field, 'type' => $type]) {
            $attribute = 'values.'.$field['id'];
            $optionIds = collect($field['options'])->reject(fn (array $option) => $option['is_hidden'])->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $fieldRules = $type->valueRules($attribute, $this->media->withCap($type->key(), (array) $field['settings'], $caps), $optionIds, $this->media);

            array_unshift($fieldRules[$attribute], $field['is_required'] ? 'required' : 'nullable');
            $rules += $fieldRules;
        }

        return $rules;
    }

    /**
     * Ids of the visible required fields that have no value in `$values` (keyed by field id). Null, an empty or whitespace-only string and an
     * empty list are no value; false and 0 are values.
     *
     * @param  array<int|string, mixed>  $values
     * @return list<int>
     */
    public function missingRequired(Category $category, array $values): array
    {
        $missing = [];

        foreach ($this->visibleFields($category) as ['field' => $field]) {
            $value = $values[$field['id']] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($field['is_required'] && ($value === null || $value === '' || $value === [])) {
                $missing[] = $field['id'];
            }
        }

        return $missing;
    }

    /**
     * The field type key (`short_text`, `number`, `multi_choice`, `images` ...) of every field `rules()` covers, by field
     * id, so a writer or reader of stored values knows which column or table a value belongs to.
     *
     * @return array<int, string>
     */
    public function fieldTypes(Category $category): array
    {
        $types = [];

        foreach ($this->visibleFields($category) as ['field' => $field, 'type' => $type]) {
            $types[(int) $field['id']] = $type->key();
        }

        return $types;
    }

    /**
     * Rules for the ad gallery of the category's main category (E2-04), under the request key `$attribute`.
     *
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @return array<string, list<mixed>>
     */
    public function galleryRules(Category $category, string $attribute = 'gallery', ?array $caps = null): array
    {
        return $this->media->forGallery($category, $attribute, $caps);
    }

    /**
     * The visible fields of the merged form, ancestors first: not hidden and not system (the gallery is not a value). A
     * field whose stored type has no class is skipped and reported, so rules() and missingRequired() skip the same fields.
     *
     * @return list<array{field: array<string, mixed>, type: FieldType}>
     */
    private function visibleFields(Category $category): array
    {
        $own = $this->tree->ownFields();
        $fields = [];

        foreach ($this->tree->path($category->id) ?? [] as $level) {
            foreach ($own[$level['id']] ?? [] as $field) {
                if ($field['is_hidden'] || $field['is_system']) {
                    continue;
                }

                try {
                    $fields[] = ['field' => $field, 'type' => $this->registry->get($field['field_type'])];
                } catch (InvalidArgumentException $e) {
                    report($e);
                }
            }
        }

        return $fields;
    }
}
