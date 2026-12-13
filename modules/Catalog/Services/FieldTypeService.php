<?php

namespace Modules\Catalog\Services;

use Modules\Catalog\FieldTypes\FieldType;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Repositories\FieldTypeRepository;

/**
 * The field type library: stored keys paired with the class that knows each type's rules.
 */
class FieldTypeService
{
    public function __construct(private FieldTypeRepository $fieldTypes, private FieldTypeRegistry $registry) {}

    /**
     * @return list<FieldType>
     */
    public function all(): array
    {
        return array_map(fn (string $key) => $this->registry->get($key), $this->fieldTypes->keys());
    }
}
