<?php

namespace Tests\Unit\Ads;

use Modules\Ads\Support\AdSlug;
use PHPUnit\Framework\TestCase;

/**
 * TC-E3-10-01 and TC-E3-10-04: the readable part of the ad address (D35).
 */
class AdSlugTest extends TestCase
{
    public function test_t_c_e3_10_01_slug_keeps_arabic_letters(): void
    {
        $this->assertSame('شقة-للايجار-في-المعادي', AdSlug::for('شقة للايجار في المعادي!'));
        $this->assertSame('iphone-15-برو', AdSlug::for('iPhone 15 برو'));
    }

    public function test_t_c_e3_10_04_slug_is_cut_to_80_characters_on_a_word_edge(): void
    {
        $title = implode(' ', array_fill(0, 30, 'كلمة'));
        $slug = AdSlug::for($title);

        $this->assertLessThanOrEqual(80, mb_strlen($slug));
        $this->assertStringEndsWith('كلمة', $slug);
        $this->assertStringNotContainsString('--', $slug);
        $this->assertSame('', AdSlug::for('!!!'));
    }

    public function test_one_long_word_is_cut_hard_at_80_characters(): void
    {
        $this->assertSame(80, mb_strlen(AdSlug::for(str_repeat('ب', 200))));
    }
}
