<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

class Date extends BaseFieldType
{
    public function key(): string
    {
        return 'date';
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return [$attribute => ['date_format:Y-m-d']];
    }
}
