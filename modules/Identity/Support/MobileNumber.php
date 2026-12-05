<?php

namespace Modules\Identity\Support;

/**
 * Egyptian mobile numbers in one canonical form: +20XXXXXXXXXX.
 */
final class MobileNumber
{
    public const PATTERN = '/^\+20(10|11|12|15)\d{8}$/';

    /** Arabic-Indic and Persian digits. */
    public static function hasArabicDigits(string $value): bool
    {
        return preg_match('/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u', $value) === 1;
    }

    public static function normalize(string $input): ?string
    {
        $number = preg_replace('/[\s\-().]/', '', $input) ?? '';
        $number = preg_replace('/^(\+20|0020)/', '', $number) ?? '';
        $number = preg_replace('/^0/', '', $number) ?? '';

        $canonical = '+20'.$number;

        return preg_match(self::PATTERN, $canonical) === 1 ? $canonical : null;
    }
}
