<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

class LongText extends BaseFieldType
{
    public function key(): string
    {
        return 'long_text';
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return [$attribute => ['string', 'max:5000']];
    }
}
