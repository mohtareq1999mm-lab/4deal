<?php

namespace Modules\Catalog\FieldTypes;

use Illuminate\Validation\Rule;
use Modules\Catalog\Services\MediaRules;

class MultiChoice extends BaseFieldType
{
    public function key(): string
    {
        return 'multi_choice';
    }

    public function canBeFiltered(): bool
    {
        return true;
    }

    public function hasOptions(): bool
    {
        return true;
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return [$attribute => ['array'], "$attribute.*" => ['integer', 'distinct', Rule::in($optionIds)]];
    }
}
