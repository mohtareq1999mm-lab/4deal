<?php

namespace Modules\Catalog\Services;

use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Models\Category;
use Throwable;

/**
 * A category's form (E2-05, PLAN D22): the fields of its ancestors from the top down, then its own, each level by
 * position. Everything is read from the cached tree and the cached field map, so a change to an ancestor field
 * shows in every category below at once and nothing is copied. System fields (the gallery, E2-04) are not part of
 * the merged fields.
 */
class CategoryFormService
{
    public function __construct(private CategoryTree $tree, private FieldTypeRegistry $registry, private MediaRules $media) {}

    /**
     * The Admin view: own and inherited fields, hidden ones included. Inherited ones carry `inherited_from` and are
     * edited only on the category they come from.
     *
     * @return list<array<string, mixed>>
     */
    public function adminFields(Category $category): array
    {
        $path = $this->tree->path($category->id) ?? [];
        $own = $this->tree->ownFields();
        $fields = [];

        foreach ($path as $node) {
            foreach ($own[$node['id']] ?? [] as $field) {
                $field['settings'] = $field['settings'] ?: (object) [];

                if ($node['id'] === $category->id) {
                    $fields[] = $field;
                } elseif (! $field['is_system']) {
                    $fields[] = [...$field, 'inherited_from' => ['id' => $node['id'], 'name' => $node['name']]];
                }
            }
        }

        return $fields;
    }

    /**
     * The public form schema. Works for hidden categories too (an ad already there can still be edited); `can_hold_ads`
     * tells the new-ad flow whether to offer it. Texts come in the language, Arabic when it is missing. A field whose stored type has no class is skipped and reported.
     *
     * @return array{category: array{id: int, name: string, can_hold_ads: bool}, fields: list<array<string, mixed>>, gallery: array<string, mixed>|null}
     */
    public function form(Category $category, string $language): array
    {
        $path = $this->tree->path($category->id) ?? [];
        $own = $this->tree->ownFields();
        $node = $path === [] ? null : $path[array_key_last($path)];
        $fields = [];

        foreach ($path as $level) {
            foreach ($own[$level['id']] ?? [] as $field) {
                if ($field['is_hidden'] || $field['is_system']) {
                    continue;
                }

                try {
                    $fields[] = $this->publicField($field, $language, $level['id'] !== $category->id);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return [
            'category' => [
                'id' => $category->id,
                'name' => $this->text($node['name'] ?? ['ar' => $category->getTranslation('name', 'ar', false), 'en' => null], $language),
                'can_hold_ads' => $node['can_hold_ads'] ?? false,
            ],
            'fields' => $fields,
            'gallery' => $this->gallery($category, $language),
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function publicField(array $field, string $language, bool $inherited): array
    {
        $type = $this->registry->get($field['field_type']);
        $placeholder = $this->text($field['placeholder'], $language);
        $out = [
            'id' => $field['id'],
            'field_type' => $field['field_type'],
            'label' => $this->text($field['label'], $language),
            'placeholder' => $placeholder === '' ? null : $placeholder,
            'is_required' => $field['is_required'],
            'is_filterable' => $field['is_filterable'],
            'inherited' => $inherited,
        ];

        if ($type->hasOptions()) {
            $out['options'] = collect($field['options'])->reject(fn (array $option) => $option['is_hidden'])
                ->map(fn (array $option): array => ['id' => $option['id'], 'name' => $this->text($option['name'], $language)])->values()->all();
        }

        if (in_array($field['field_type'], ['images', 'video'], true)) {
            $out['limits'] = $this->media->limits($field['field_type'], (array) $field['settings']);
        }

        if (((array) $field['settings']) !== []) {
            $out['settings'] = $field['settings'];
        }

        return $out;
    }

    /**
     * The gallery configuration from the main category's system Images field, limits resolved against the settings; null when it has none.
     *
     * @return array<string, mixed>|null
     */
    private function gallery(Category $category, string $language): ?array
    {
        $field = $this->media->galleryField($category);

        if ($field === null) {
            return null;
        }

        return [
            'field_id' => $field['id'],
            'label' => $this->text($field['label'], $language),
            'is_required' => $field['is_required'],
            'limits' => $this->media->limits('images', (array) $field['settings']),
        ];
    }

    /**
     * @param  array{ar?: string|null, en?: string|null}  $texts
     */
    private function text(array $texts, string $language): string
    {
        return $this->tree->pickText($texts, $language);
    }
}
