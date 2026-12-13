<?php

namespace Modules\Catalog\FieldTypes;

class Images extends MediaFieldType
{
    public function key(): string
    {
        return 'images';
    }

    public function settings(): array
    {
        return ['max_files', 'max_size_mb'];
    }

    protected function filesCeiling(): int
    {
        return 30;
    }

    protected function sizeCeiling(): int
    {
        return 20;
    }
}
