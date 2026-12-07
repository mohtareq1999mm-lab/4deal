<?php

namespace Modules\Catalog\FieldTypes;

/**
 * One input type of the library. Value rules per type come with E2-02 stage S8.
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

    public function canBeFiltered(): bool;

    public function hasOptions(): bool;
}
