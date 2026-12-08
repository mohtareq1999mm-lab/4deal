<?php

namespace Modules\Catalog\Repositories;

use Modules\Catalog\Models\FieldType;

class EloquentFieldTypeRepository implements FieldTypeRepository
{
    public function keys(): array
    {
        return FieldType::query()->orderBy('id')->pluck('key')->all();
    }

    public function idForKey(string $key): int
    {
        return (int) FieldType::query()->where('key', $key)->value('id');
    }
}
