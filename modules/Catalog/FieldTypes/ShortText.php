<?php

namespace Modules\Catalog\FieldTypes;

use Modules\Catalog\Services\MediaRules;

class ShortText extends BaseFieldType
{
    public function key(): string
    {
        return 'short_text';
    }

    public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
    {
        return [$attribute => ['string', 'max:255']];
    }
}
