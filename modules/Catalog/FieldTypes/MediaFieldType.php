<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

/**
 * Shared limits of the media types (E2-04): `max_files` and `max_size_mb` are empty (the setting applies) or a whole number from 1 up to the setting's own maximum range.
 */
abstract class MediaFieldType extends BaseFieldType
{
    /** Highest `max_files` the Admin may set (the maximum of the matching public setting). */
    abstract protected function filesCeiling(): int;

    /** Highest `max_size_mb` the Admin may set. */
    abstract protected function sizeCeiling(): int;

    public function settingsRules(): array
    {
        return [
            'max_files' => ['nullable', 'integer', 'min:1', 'max:'.$this->filesCeiling()],
            'max_size_mb' => ['nullable', 'integer', 'min:1', 'max:'.$this->sizeCeiling()],
        ];
    }

    public function castSettings(array $settings): array
    {
        foreach (['max_files', 'max_size_mb'] as $name) {
            if (isset($settings[$name]) && is_numeric($settings[$name])) {
                $settings[$name] = (int) $settings[$name];
            }
        }

        return $settings;
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return $media->rules($this->key(), $settings, $attribute);
    }
}
