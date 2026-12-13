<?php

namespace Modules\Catalog\FieldTypes;

/**
 * Defaults for the common case: no settings, not filterable, no options. A type overrides what differs.
 */
abstract class BaseFieldType implements FieldType
{
    public function settings(): array
    {
        return [];
    }

    public function settingsRules(): array
    {
        return [];
    }

    public function castSettings(array $settings): array
    {
        return $settings;
    }

    public function canBeFiltered(): bool
    {
        return false;
    }

    public function hasOptions(): bool
    {
        return false;
    }
}
