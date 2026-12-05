<?php

namespace Modules\Identity\Support;

/**
 * The public top-10k common password list (storage/app/passwords-top10k.txt), case-insensitive.
 */
final class CommonPasswords
{
    /** @var array<string, true>|null */
    private static ?array $list = null;

    public static function contains(string $password): bool
    {
        self::$list ??= array_fill_keys(
            array_map('strtolower', file(storage_path('app/passwords-top10k.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []),
            true,
        );

        return isset(self::$list[mb_strtolower(trim($password))]);
    }
}
