<?php

namespace Modules\Ads\Support;

use Illuminate\Support\Str;

/**
 * The readable part of the ad address `/ads/{id}-{slug}` (D35).
 */
final class AdSlug
{
    public const MAX_LENGTH = 80;

    /**
     * Arabic letters are kept (no transliteration), the result is cut to 80 characters on a word edge, or hard when
     * the first word is longer than that. Empty when the title has no letters or digits.
     */
    public static function for(string $title): string
    {
        $slug = Str::slug($title, '-', null);

        if (mb_strlen($slug) <= self::MAX_LENGTH) {
            return $slug;
        }

        $cut = mb_substr($slug, 0, self::MAX_LENGTH);

        if (mb_substr($slug, self::MAX_LENGTH, 1) !== '-' && ($edge = mb_strrpos($cut, '-')) !== false) {
            $cut = mb_substr($cut, 0, $edge);
        }

        return rtrim($cut, '-');
    }

    public static function pathFor(int $id, string $title): string
    {
        $slug = self::for($title);

        return '/ads/'.$id.($slug === '' ? '' : '-'.$slug);
    }
}
