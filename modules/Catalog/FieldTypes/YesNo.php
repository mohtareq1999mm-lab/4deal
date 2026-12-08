<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

class YesNo extends BaseFieldType
{
    public function key(): string
    {
        return 'boolean';
    }

    public function canBeFiltered(): bool
    {
        return true;
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return [$attribute => ['boolean']];
    }
}
