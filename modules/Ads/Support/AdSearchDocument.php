<?php

namespace Modules\Ads\Support;

use App\Support\Search\SearchTextNormalizer;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Locations\Models\Location;

/**
 * The search document of an ad (Epic 7 D4) and the rule for who may be in the index (D4, D14): the ad is live, not past
 * `expires_at`, not deleted, and its category with every ancestor and its area with its governorate are not hidden.
 * With `$memoize` the category, location, field and option lookups are kept for the life of the object: use it
 * for one bulk rebuild only, never in a long-lived worker.
 */
class AdSearchDocument
{
    /** The rank of a pinned ad is 0, of a category-top queue ad 1, of a free ad 2; `placement_order` orders ads of one rank (Epic 8 D3). */
    public const PINNED_PLACEMENT_RANK = 0;

    public const QUEUE_PLACEMENT_RANK = 1;

    public const FREE_PLACEMENT_RANK = 2;

    /** @var array<int, array{parent_id: int|null, hidden: bool}|null> */
    private array $categories = [];

    /** @var array<int, array{parent_id: int|null, hidden: bool}|null> */
    private array $locations = [];

    /** @var array<int, string> */
    private array $fieldTypes = [];

    /** @var array<int, string> */
    private array $optionTexts = [];

    public function __construct(private bool $memoize = false) {}

    public function shouldBeSearchable(Ad $ad): bool
    {
        return $ad->status === AdStatus::Live
            && $ad->expires_at !== null
            && $ad->expires_at->isFuture()
            && ! $ad->trashed()
            && $this->categoryChain($ad->category_id, true) !== null
            && $this->locationChain($ad->area_id, true) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Ad $ad): array
    {
        $categoryIds = $this->categoryChain($ad->category_id, false) ?? [$ad->category_id];
        $locationIds = $this->locationChain($ad->area_id, false) ?? [$ad->area_id];
        $values = $ad->fieldValues;
        $fields = $this->typedValues($values->all());
        $texts = $this->texts($values->all());

        return [
            'id' => $ad->id,
            'title' => SearchTextNormalizer::normalize($ad->title),
            'description' => SearchTextNormalizer::normalize($ad->description),
            'fields_text' => $texts['fields'],
            'options_text' => $texts['options'],
            'category_id' => $ad->category_id,
            'category_ids' => $categoryIds,
            'area_id' => $ad->area_id,
            'governorate_id' => $locationIds[1] ?? null,
            'price' => $ad->price,
            'published_at' => $ad->published_at?->timestamp,
            'expires_at' => $ad->expires_at?->timestamp,
            'is_featured' => $ad->subscription_id !== null,
            'placement_rank' => $ad->queue_category_id === null ? self::FREE_PLACEMENT_RANK : ($ad->queue_pin_position === null ? self::QUEUE_PLACEMENT_RANK : self::PINNED_PLACEMENT_RANK),
            'placement_order' => (int) ($ad->queue_pin_position ?? $ad->queue_position),
            'good_review_count' => (int) $ad->good_review_count,
            'rating_average' => (float) $ad->rating_average,
            'fields' => (object) $fields,
        ];
    }

    /**
     * The category and its ancestors, leaf first; null when `$visibleOnly` and any of them is hidden or missing.
     *
     * @return list<int>|null
     */
    private function categoryChain(int $categoryId, bool $visibleOnly): ?array
    {
        $ids = [];

        for ($id = $categoryId; $id !== null; $id = $row['parent_id']) {
            $row = $this->category($id);

            if ($row === null || in_array($id, $ids, true) || ($visibleOnly && $row['hidden'])) {
                return $visibleOnly ? null : $ids;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * The area and its governorate, area first.
     *
     * @return list<int>|null
     */
    private function locationChain(int $areaId, bool $visibleOnly): ?array
    {
        $ids = [];

        for ($id = $areaId; $id !== null; $id = $row['parent_id']) {
            $row = $this->location($id);

            if ($row === null || in_array($id, $ids, true) || ($visibleOnly && $row['hidden'])) {
                return $visibleOnly ? null : $ids;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * @return array{parent_id: int|null, hidden: bool}|null
     */
    private function category(int $id): ?array
    {
        if ($this->memoize && array_key_exists($id, $this->categories)) {
            return $this->categories[$id];
        }

        $category = Category::query()->find($id, ['id', 'parent_id', 'hidden_at']);
        $row = $category === null ? null : ['parent_id' => $category->parent_id, 'hidden' => $category->hidden_at !== null];

        return $this->memoize ? $this->categories[$id] = $row : $row;
    }

    /**
     * @return array{parent_id: int|null, hidden: bool}|null
     */
    private function location(int $id): ?array
    {
        if ($this->memoize && array_key_exists($id, $this->locations)) {
            return $this->locations[$id];
        }

        $location = Location::query()->find($id, ['id', 'parent_id', 'hidden_at']);
        $row = $location === null ? null : ['parent_id' => $location->parent_id, 'hidden' => $location->hidden_at !== null];

        return $this->memoize ? $this->locations[$id] = $row : $row;
    }

    /**
     * @param  list<AdFieldValue>  $values
     * @return array<int, mixed> typed value by field id
     */
    private function typedValues(array $values): array
    {
        $types = $this->fieldTypeKeys(array_values(array_unique(array_map(fn ($value): int => $value->category_field_id, $values))));
        $fields = [];

        foreach ($values as $value) {
            $key = (string) $value->category_field_id;

            match ($types[$value->category_field_id] ?? null) {
                'number' => $fields[$key] = $value->value_number === null ? null : (float) $value->value_number,
                'boolean' => $fields[$key] = $value->value_boolean,
                'date' => $fields[$key] = $value->value_date?->timestamp,
                'single_choice' => $fields[$key] = $value->option_id,
                'multi_choice' => $fields[$key] = [...($fields[$key] ?? []), $value->option_id],
                default => null,
            };
        }

        return array_filter($fields, fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  list<AdFieldValue>  $values
     * @return array{fields: string, options: string}
     */
    private function texts(array $values): array
    {
        $types = $this->fieldTypeKeys(array_values(array_unique(array_map(fn ($value): int => $value->category_field_id, $values))));
        $fieldTexts = [];
        $optionIds = [];

        foreach ($values as $value) {
            if ($value->value_text !== null && in_array($types[$value->category_field_id] ?? null, ['short_text', 'long_text'], true)) {
                $fieldTexts[] = SearchTextNormalizer::normalize($value->value_text);
            }

            if ($value->option_id !== null) {
                $optionIds[] = $value->option_id;
            }
        }

        return ['fields' => implode(' ', $fieldTexts), 'options' => implode(' ', $this->optionNames($optionIds))];
    }

    /**
     * @param  list<int>  $fieldIds
     * @return array<int, string>
     */
    private function fieldTypeKeys(array $fieldIds): array
    {
        $missing = $this->memoize ? array_values(array_diff($fieldIds, array_keys($this->fieldTypes))) : $fieldIds;

        if ($missing !== []) {
            $found = CategoryField::query()->with('fieldType')->whereKey($missing)->get()
                ->mapWithKeys(fn (CategoryField $field): array => [$field->id => $field->fieldType->key])->all();

            if ($this->memoize) {
                $this->fieldTypes += $found;
            } else {
                return $found;
            }
        }

        return $this->fieldTypes;
    }

    /**
     * Option names in Arabic and English, normalized.
     *
     * @param  list<int>  $optionIds
     * @return list<string>
     */
    private function optionNames(array $optionIds): array
    {
        $names = [];

        foreach (array_unique($optionIds) as $optionId) {
            if ($this->memoize && isset($this->optionTexts[$optionId])) {
                $names[] = $this->optionTexts[$optionId];

                continue;
            }

            $option = CategoryFieldOption::query()->find($optionId);
            $text = $option === null ? '' : SearchTextNormalizer::normalize(implode(' ', array_filter($option->getTranslations('name'))));

            if ($this->memoize) {
                $this->optionTexts[$optionId] = $text;
            }

            $names[] = $text;
        }

        return array_values(array_filter($names));
    }
}
