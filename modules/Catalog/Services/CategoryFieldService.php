<?php

namespace Modules\Catalog\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\FieldTypes\FieldType;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Repositories\CategoryFieldRepository;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Repositories\FieldTypeRepository;

/**
 * The Admin side of category fields and their options (E2-03). Fields and options are hidden, never deleted, and a
 * field's type never changes. Writes that can change the label rule take the tree-level lock first (the same one a
 * category move takes), then lock their own rows. Every write is audited in its transaction, then the cached tree
 * is cleared once it has committed.
 */
class CategoryFieldService
{
    public function __construct(
        private CategoryFieldRepository $fields,
        private CategoryRepository $categories,
        private FieldTypeRepository $fieldTypes,
        private FieldTypeRegistry $registry,
        private CategoryFieldLabels $labels,
        private CategoryTree $tree,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, string|null>  $label  Language code to text; Arabic is required.
     * @param  array<string, string|null>  $placeholder
     * @param  array<string, mixed>  $settings  Only the names the type accepts.
     */
    public function add(Admin $actor, Category $category, string $typeKey, array $label, array $placeholder, bool $isRequired, bool $isFilterable, array $settings): CategoryField
    {
        $type = $this->registry->get($typeKey);
        $label = $this->cleanTexts($label);
        $placeholder = $this->cleanTexts($placeholder);
        $settings = $type->castSettings($this->cleanSettings($settings));
        $this->assertSettings($type, $settings);
        $this->assertFilterable($type, $isFilterable);

        $field = DB::transaction(function () use ($actor, $category, $typeKey, $label, $placeholder, $isRequired, $isFilterable, $settings): CategoryField {
            $this->categories->lockTree();
            $category = $this->categories->findForUpdate($category->id) ?? throw new ApiException(ErrorCode::NotFound);
            $this->labels->assertFree($category, $label['ar']);

            $field = $this->fields->create([
                'category_id' => $category->id,
                'field_type_id' => $this->fieldTypes->idForKey($typeKey),
                'label' => $label,
                'placeholder' => $placeholder,
                'is_required' => $isRequired,
                'is_filterable' => $isFilterable,
                'settings' => $settings === [] ? null : $settings,
                'position' => $this->fields->nextPosition($category->id),
            ]);
            $this->audit->log('category_field.created', $field, new: [
                'category' => $category->id, 'type' => $typeKey, 'label' => $label, 'placeholder' => $placeholder,
                'is_required' => $isRequired, 'is_filterable' => $isFilterable, 'settings' => $settings, 'order' => $field->position,
            ], actor: $actor);

            return $field;
        });

        $this->tree->forget();

        return $field->load(['fieldType', 'options']);
    }

    /**
     * Changes only the keys present in $changes (label, placeholder, is_required, is_filterable, settings). The type is not among them.
     * Settings are merged over the stored ones (a null value removes a key). Nothing is written, audited or cleared when no value differs.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(Admin $actor, CategoryField $field, array $changes): CategoryField
    {
        $changes = Arr::only($changes, ['label', 'placeholder', 'is_required', 'is_filterable', 'settings']);

        foreach (['label', 'placeholder'] as $key) {
            if (array_key_exists($key, $changes)) {
                $changes[$key] = $this->cleanTexts($changes[$key] ?? []);
            }
        }

        $changed = false;

        DB::transaction(function () use ($actor, &$field, $changes, &$changed): void {
            $this->categories->lockTree();
            $field = $this->fields->findForUpdate($field->id) ?? throw new ApiException(ErrorCode::NotFound);
            $type = $this->registry->get($field->fieldType->key);

            if (array_key_exists('settings', $changes)) {
                $changes['settings'] = $type->castSettings($this->cleanSettings(array_merge($field->settings ?? [], $changes['settings'] ?? [])));
                $this->assertSettings($type, $changes['settings']);
            }

            if (($changes['is_filterable'] ?? false) === true) {
                $this->assertFilterable($type, true);
            }

            $old = [];
            $new = [];

            foreach ($changes as $key => $value) {
                $current = match ($key) {
                    'label', 'placeholder' => $field->getTranslations($key),
                    'settings' => $field->settings ?? [],
                    default => $field->{$key},
                };

                if ($current != $value) {
                    $old[$key] = $current;
                    $new[$key] = $value;
                }
            }

            if ($new === []) {
                return;
            }

            if (isset($new['label']) && $field->hidden_at === null && ! $field->is_system) {
                $this->labels->assertFree($this->categories->find($field->category_id) ?? throw new ApiException(ErrorCode::NotFound), $new['label']['ar'], $field->id);
            }

            $changed = true;
            $write = $new;

            if (isset($write['settings'])) {
                $write['settings'] = $write['settings'] === [] ? null : $write['settings'];
            }

            $this->fields->update($field, $write);
            $this->audit->log('category_field.updated', $field, $old, $new, actor: $actor);
        });

        if ($changed) {
            $this->tree->forget();
        }

        return $field->load(['fieldType', 'options']);
    }

    public function hide(Admin $actor, CategoryField $field): CategoryField
    {
        return $this->setHidden($actor, $field, true);
    }

    public function show(Admin $actor, CategoryField $field): CategoryField
    {
        return $this->setHidden($actor, $field, false);
    }

    /**
     * @param  list<int>  $ids  Exactly the category's own field ids (hidden ones too), in the new order.
     */
    public function reorder(Admin $actor, Category $category, array $ids): void
    {
        DB::transaction(function () use ($actor, $category, $ids): void {
            $category = $this->categories->findForUpdate($category->id) ?? throw new ApiException(ErrorCode::NotFound);
            $current = $this->fields->idsOf($category->id);
            $this->assertSameIds($current, $ids);
            $this->fields->setPositions($ids);
            $this->audit->log('category_field.reordered', $category, ['order' => $current], ['order' => $ids], actor: $actor);
        });

        $this->tree->forget();
    }

    /**
     * @param  array<string, string|null>  $name  Language code to text; Arabic is required.
     */
    public function addOption(Admin $actor, CategoryField $field, array $name): CategoryFieldOption
    {
        $name = $this->cleanTexts($name);

        $option = DB::transaction(function () use ($actor, $field, $name): CategoryFieldOption {
            $field = $this->fields->findForUpdate($field->id) ?? throw new ApiException(ErrorCode::NotFound);

            if (! $this->registry->get($field->fieldType->key)->hasOptions()) {
                throw new ApiException(ErrorCode::ValidationFailed, ['field' => [ErrorCode::ValidationFailed->message()]]);
            }

            $option = $this->fields->createOption(['category_field_id' => $field->id, 'name' => $name, 'position' => $this->fields->nextOptionPosition($field->id)]);
            $this->audit->log('category_field_option.created', $option, new: ['field' => $field->id, 'name' => $name, 'order' => $option->position], actor: $actor);

            return $option;
        });

        $this->tree->forget();

        return $option;
    }

    /**
     * @param  array<string, string|null>  $name
     */
    public function renameOption(Admin $actor, CategoryFieldOption $option, array $name): CategoryFieldOption
    {
        $name = $this->cleanTexts($name);

        DB::transaction(function () use ($actor, &$option, $name): void {
            $option = $this->fields->findOptionForUpdate($option->id) ?? throw new ApiException(ErrorCode::NotFound);
            $old = $option->getTranslations('name');
            $this->fields->updateOption($option, ['name' => $name]);
            $this->audit->log('category_field_option.updated', $option, ['name' => $old], ['name' => $name], actor: $actor);
        });

        $this->tree->forget();

        return $option;
    }

    public function hideOption(Admin $actor, CategoryFieldOption $option): CategoryFieldOption
    {
        return $this->setOptionHidden($actor, $option, true);
    }

    public function showOption(Admin $actor, CategoryFieldOption $option): CategoryFieldOption
    {
        return $this->setOptionHidden($actor, $option, false);
    }

    /**
     * @param  list<int>  $ids  Exactly the field's option ids (hidden ones too), in the new order.
     */
    public function reorderOptions(Admin $actor, CategoryField $field, array $ids): void
    {
        DB::transaction(function () use ($actor, $field, $ids): void {
            $field = $this->fields->findForUpdate($field->id) ?? throw new ApiException(ErrorCode::NotFound);
            $current = $this->fields->optionIdsOf($field->id);
            $this->assertSameIds($current, $ids);
            $this->fields->setOptionPositions($ids);
            $this->audit->log('category_field_option.reordered', $field, ['order' => $current], ['order' => $ids], actor: $actor);
        });

        $this->tree->forget();
    }

    /**
     * A repeat call changes nothing. Showing a field runs the label rule again, since it becomes visible.
     */
    private function setHidden(Admin $actor, CategoryField $field, bool $hidden): CategoryField
    {
        $changed = false;

        DB::transaction(function () use ($actor, &$field, $hidden, &$changed): void {
            $this->categories->lockTree();
            $field = $this->fields->findForUpdate($field->id) ?? throw new ApiException(ErrorCode::NotFound);

            if (($field->hidden_at !== null) === $hidden) {
                return;
            }

            if ($hidden && $field->is_system) {
                throw new ApiException(ErrorCode::CatalogSystemField);
            }

            if (! $hidden && ! $field->is_system) {
                $this->labels->assertFree($this->categories->find($field->category_id) ?? throw new ApiException(ErrorCode::NotFound), trim((string) $field->getTranslation('label', 'ar', false)), $field->id);
            }

            $changed = true;
            $this->fields->update($field, ['hidden_at' => $hidden ? now() : null]);
            $this->audit->log($hidden ? 'category_field.hidden' : 'category_field.shown', $field, actor: $actor);
        });

        if ($changed) {
            $this->tree->forget();
        }

        return $field->load(['fieldType', 'options']);
    }

    private function setOptionHidden(Admin $actor, CategoryFieldOption $option, bool $hidden): CategoryFieldOption
    {
        $changed = false;

        DB::transaction(function () use ($actor, &$option, $hidden, &$changed): void {
            $option = $this->fields->findOptionForUpdate($option->id) ?? throw new ApiException(ErrorCode::NotFound);

            if (($option->hidden_at !== null) === $hidden) {
                return;
            }

            $changed = true;
            $this->fields->updateOption($option, ['hidden_at' => $hidden ? now() : null]);
            $this->audit->log($hidden ? 'category_field_option.hidden' : 'category_field_option.shown', $option, actor: $actor);
        });

        if ($changed) {
            $this->tree->forget();
        }

        return $option;
    }

    private function assertFilterable(FieldType $type, bool $isFilterable): void
    {
        if ($isFilterable && ! $type->canBeFiltered()) {
            throw new ApiException(ErrorCode::CatalogFieldNotFilterable, ['is_filterable' => [ErrorCode::CatalogFieldNotFilterable->message()]]);
        }
    }

    /**
     * Refuses setting names the type does not accept and values its rules reject (422 validation.failed, errors under settings.*).
     *
     * @param  array<string, mixed>  $settings
     */
    private function assertSettings(FieldType $type, array $settings): void
    {
        $errors = [];

        foreach (array_diff(array_keys($settings), $type->settings()) as $name) {
            $errors["settings.$name"] = [ErrorCode::ValidationFailed->message()];
        }

        foreach (Validator::make($settings, $type->settingsRules())->errors()->messages() as $name => $messages) {
            $errors["settings.$name"] = $messages;
        }

        if ($errors !== []) {
            throw new ApiException(ErrorCode::ValidationFailed, $errors);
        }
    }

    /**
     * @param  list<int>  $current
     * @param  list<int>  $ids
     */
    private function assertSameIds(array $current, array $ids): void
    {
        sort($current);
        sort($ids);

        if ($current !== $ids) {
            throw new ApiException(ErrorCode::ValidationFailed, ['ids' => [ErrorCode::ValidationFailed->message()]]);
        }
    }

    /**
     * Keeps Arabic and English, trimmed; an empty text is dropped so English falls back to Arabic.
     *
     * @param  array<string, string|null>  $texts
     * @return array<string, string>
     */
    private function cleanTexts(array $texts): array
    {
        return array_filter(array_map(fn (?string $text): string => trim((string) $text), Arr::only($texts, ['ar', 'en'])), fn (string $text): bool => $text !== '');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function cleanSettings(array $settings): array
    {
        return array_filter($settings, fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
