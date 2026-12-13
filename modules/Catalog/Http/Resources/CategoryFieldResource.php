<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Models\CategoryField;

/**
 * One own field of a category with its options, hidden options included (the Admin screen).
 *
 * @property CategoryField $resource
 */
class CategoryFieldResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $field = $this->resource;

        return [
            'id' => $field->id,
            'category_id' => $field->category_id,
            'field_type' => $field->fieldType->key,
            'label' => self::texts($field, 'label'),
            'placeholder' => self::texts($field, 'placeholder'),
            'is_required' => $field->is_required,
            'is_filterable' => $field->is_filterable,
            'is_system' => $field->is_system,
            'is_active' => ! $field->is_system || $field->category->parent_id === null,
            'is_hidden' => $field->hidden_at !== null,
            'position' => $field->position,
            'settings' => $field->settings ?: (object) [],
            'inherited_from' => null,
            'options' => CategoryFieldOptionResource::collection($field->options)->resolve(),
        ];
    }

    /**
     * @return array{ar: string|null, en: string|null}
     */
    private static function texts(CategoryField $field, string $attribute): array
    {
        return ['ar' => (($text = $field->getTranslation($attribute, 'ar', false)) === '' ? null : $text), 'en' => (($text = $field->getTranslation($attribute, 'en', false)) === '' ? null : $text)];
    }
}
