<?php

namespace Modules\Catalog\FieldTypes;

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
}
