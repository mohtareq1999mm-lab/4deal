<?php

namespace Modules\Catalog\Repositories;

interface FieldTypeRepository
{
    /**
     * Keys of every stored field type, oldest first.
     *
     * @return list<string>
     */
    public function keys(): array;

    public function idForKey(string $key): int;
}
