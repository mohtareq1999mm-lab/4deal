<?php

namespace Modules\Authorization;

use BackedEnum;

/**
 * Collects every module's Enums/Permission.php. A module adds permissions only by editing its own enum.
 */
class PermissionRegistry
{
    /**
     * @return list<string>
     */
    public function all(): array
    {
        $names = [];

        foreach (glob(dirname(__DIR__).'/*/Enums/Permission.php') ?: [] as $file) {
            $class = 'Modules\\'.basename(dirname($file, 2)).'\\Enums\\Permission';

            if (is_a($class, BackedEnum::class, true)) {
                foreach ($class::cases() as $case) {
                    $names[] = (string) $case->value;
                }
            }
        }

        return $names;
    }
}
