<?php

namespace Modules\Ads\Support;

use Illuminate\Support\Collection;
use Modules\Ads\Models\AdFieldValue;

/**
 * Turns the values of a form into typed `ad_field_values` rows and back (ADR 0011). A multiple-choice value is one row
 * per option. Images and video fields are not here: their files are `ad_media` rows.
 */
final class AdFieldValues
{
    public const MEDIA_TYPES = ['images', 'video'];

    /**
     * @param  array<int, string>  $types  Field type key by field id.
     * @param  array<int|string, mixed>  $values  Values by field id.
     * @return list<array<string, mixed>>
     */
    public static function toRows(array $types, array $values): array
    {
        $rows = [];

        foreach ($types as $fieldId => $type) {
            $value = $values[$fieldId] ?? null;

            if (in_array($type, self::MEDIA_TYPES, true) || $value === null || $value === '' || $value === []) {
                continue;
            }

            $base = ['category_field_id' => $fieldId];

            $rows = [...$rows, ...match ($type) {
                'number' => [$base + ['value_number' => $value]],
                'boolean' => [$base + ['value_boolean' => (bool) $value]],
                'date' => [$base + ['value_date' => $value]],
                'single_choice' => [$base + ['option_id' => (int) $value]],
                'multi_choice' => array_map(fn ($optionId): array => $base + ['option_id' => (int) $optionId], (array) $value),
                default => [$base + ['value_text' => (string) $value]],
            }];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, AdFieldValue>  $rows
     * @param  array<int, string>  $types  Field type key by field id; fields not in it are not shown.
     * @return array<int, mixed>
     */
    public static function fromRows(Collection $rows, array $types): array
    {
        $values = [];

        foreach ($rows->groupBy('category_field_id') as $fieldId => $fieldRows) {
            $type = $types[$fieldId] ?? null;
            $row = $fieldRows->first();

            if ($type === null) {
                continue;
            }

            $values[$fieldId] = match ($type) {
                'number' => $row->value_number + 0,
                'boolean' => $row->value_boolean,
                'date' => $row->value_date?->format('Y-m-d'),
                'single_choice' => $row->option_id,
                'multi_choice' => $fieldRows->pluck('option_id')->map(fn ($id): int => (int) $id)->values()->all(),
                default => $row->value_text,
            };
        }

        return $values;
    }
}
