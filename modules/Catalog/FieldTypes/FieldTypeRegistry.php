<?php

namespace Modules\Catalog\FieldTypes;

use InvalidArgumentException;
use LogicException;
use ReflectionClass;

/**
 * Maps a `field_types.key` to its class. A new type is one class in this folder plus one row.
 */
class FieldTypeRegistry
{
    /** @var array<string, FieldType> */
    private array $byKey = [];

    /**
     * @param  list<class-string<FieldType>>  $classes
     */
    public function __construct(array $classes)
    {
        foreach ($classes as $class) {
            $type = new $class;

            if (isset($this->byKey[$type->key()])) {
                throw new LogicException("Two field type classes use the key [{$type->key()}].");
            }

            $this->byKey[$type->key()] = $type;
        }
    }

    /** Every concrete FieldType class in this folder. */
    public static function discover(): self
    {
        $classes = [];

        foreach (glob(__DIR__.'/*.php') ?: [] as $file) {
            $class = __NAMESPACE__.'\\'.basename($file, '.php');

            if (is_a($class, FieldType::class, true) && (new ReflectionClass($class))->isInstantiable()) {
                $classes[] = $class;
            }
        }

        return new self($classes);
    }

    public function get(string $key): FieldType
    {
        return $this->byKey[$key] ?? throw new InvalidArgumentException("No field type class for key [$key].");
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->byKey);
    }
}
