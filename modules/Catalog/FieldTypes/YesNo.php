<?php

namespace Modules\Catalog\FieldTypes;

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
}
