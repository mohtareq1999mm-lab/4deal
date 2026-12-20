<?php

namespace Tests\Unit\Search;

use App\Support\Search\SearchTextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SearchTextNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function foldingCases(): array
    {
        return [
            'alef with hamza above' => ['أحمد', 'احمد'],
            'alef with hamza below' => ['إسلام', 'اسلام'],
            'alef with madda' => ['آلة', 'اله'],
            'taa marbuta to haa' => ['سيارة', 'سياره'],
            'alef maqsura to yaa' => ['مستشفى', 'مستشفي'],
            'diacritics removed' => ['مُحَمَّد', 'محمد'],
            'tatweel removed' => ['شـــقة', 'شقه'],
            'plain text unchanged' => ['شقه للايجار', 'شقه للايجار'],
            'latin unchanged' => ['iPhone 13', 'iPhone 13'],
            'empty string' => ['', ''],
        ];
    }

    #[DataProvider('foldingCases')]
    public function test_t_c_e7_02_02_normalizer_folds_alef_forms_taa_marbuta_alef_maqsura_diacritics_and_tatweel(string $input, string $expected): void
    {
        $this->assertSame($expected, SearchTextNormalizer::normalize($input));
    }

    public function test_t_c_e7_02_02_every_spelling_of_one_word_gives_the_same_text(): void
    {
        $spellings = ['إيجار', 'ايجار', 'آيجار', 'ايـــجار', 'اِيجار'];

        $this->assertCount(1, array_unique(array_map(SearchTextNormalizer::normalize(...), $spellings)));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function digitCases(): array
    {
        return [
            'arabic-indic digits' => ['٠١٢٣٤٥٦٧٨٩', '0123456789'],
            'eastern arabic digits' => ['۰۱۲۳۴۵۶۷۸۹', '0123456789'],
            'mixed in a sentence' => ['سيارة موديل ٢٠٢٣ بسعر ۱۵۰۰۰۰', 'سياره موديل 2023 بسعر 150000'],
            'western digits unchanged' => ['2023', '2023'],
        ];
    }

    #[DataProvider('digitCases')]
    public function test_t_c_e7_02_03_normalizer_turns_arabic_indic_and_eastern_digits_into_western_digits(string $input, string $expected): void
    {
        $this->assertSame($expected, SearchTextNormalizer::normalize($input));
    }
}
