<?php

namespace Modules\Catalog\FieldTypes;

use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Modules\Catalog\Services\MediaRules;

class Number extends BaseFieldType
{
    public function key(): string
    {
        return 'number';
    }

    public function settings(): array
    {
        return ['min', 'max', 'decimals'];
    }

    public function settingsRules(): array
    {
        return [
            'min' => ['nullable', 'numeric'],
            'max' => ['nullable', 'numeric', Rule::when(fn (Fluent $settings): bool => $settings->get('min') !== null, ['gte:min'])],
            'decimals' => ['nullable', 'integer', 'between:0,2'],
        ];
    }

    public function castSettings(array $settings): array
    {
        foreach (['min', 'max'] as $name) {
            if (isset($settings[$name]) && is_numeric($settings[$name])) {
                $settings[$name] = $settings[$name] + 0;
            }
        }

        if (isset($settings['decimals']) && is_numeric($settings['decimals'])) {
            $settings['decimals'] = (int) $settings['decimals'];
        }

        return $settings;
    }

    public function canBeFiltered(): bool
    {
        return true;
    }

    /**
     * Unset decimals allows up to 2 decimal places.
     */
    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        $rules = ['numeric', 'decimal:0,'.($settings['decimals'] ?? 2)];

        foreach (['min', 'max'] as $bound) {
            if (isset($settings[$bound])) {
                $rules[] = "$bound:{$settings[$bound]}";
            }
        }

        return [$attribute => $rules];
    }
}
