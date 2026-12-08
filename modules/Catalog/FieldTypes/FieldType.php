<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

/**
 * One input type of the library.
 */
interface FieldType
{
    /** The `field_types.key` this class belongs to. */
    public function key(): string;

    /**
     * Names of the settings a category field of this type accepts.
     *
     * @return list<string>
     */
    public function settings(): array;

    /**
     * Laravel validation rules for the values of `settings()`, keyed by setting name. A setting without a rule accepts anything.
     *
     * @return array<string, mixed>
     */
    public function settingsRules(): array;

    /**
     * Turns validated settings into their stored types (numbers as numbers, not strings).
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function castSettings(array $settings): array;

    /**
     * Laravel rules for one value of a field of this type (E2-02), keyed by request attribute: `$attribute` itself and,
     * for lists, `$attribute.*`. Whether the field is required is added by the caller, not here.
     *
     * @param  array<string, mixed>  $settings  The field's own settings.
     * @param  list<int>  $optionIds  Ids of the field's visible options.
     * @return array<string, list<mixed>>
     */
    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array;

    public function canBeFiltered(): bool;

    public function hasOptions(): bool;
}
