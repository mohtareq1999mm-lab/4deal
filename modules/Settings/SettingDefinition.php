<?php

namespace Modules\Settings;

/**
 * One setting as defined in code. min and max are numbers for int settings and a length for strings.
 */
final readonly class SettingDefinition
{
    public function __construct(
        public string $key,
        public string $type,
        public mixed $default,
        public string $permission,
        public string $appliesTo,
        public ?int $min = null,
        public ?int $max = null,
        public bool $public = false,
    ) {}
}
