<?php

namespace Modules\Catalog\FieldTypes;

class LongText extends BaseFieldType
{
    public function key(): string
    {
        return 'long_text';
    }
}
