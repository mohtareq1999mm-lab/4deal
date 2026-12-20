<?php

namespace App\Support\Search;

/**
 * The one text folding for search (D2, D20), used for the indexed text and for the query so both sides match
 * on any engine: alef forms to alef, taa marbuta to haa, alef maqsura to yaa, diacritics and tatweel removed,
 * Arabic-Indic and Eastern Arabic digits to 0 to 9.
 */
final class SearchTextNormalizer
{
    public static function normalize(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        return strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }
}
