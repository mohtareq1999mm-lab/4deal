<?php

namespace Modules\Catalog\FieldTypes;

class SingleChoice extends BaseFieldType
{
    public function key(): string
    {
        return 'single_choice';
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
