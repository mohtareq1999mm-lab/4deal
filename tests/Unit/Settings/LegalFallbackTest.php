<?php

namespace Tests\Unit\Settings;

use Modules\Settings\Models\LegalDocumentVersion;
use Tests\TestCase;

class LegalFallbackTest extends TestCase
{
    public function test_t_c_e1_07_04_missing_english_falls_back_to_arabic(): void
    {
        $version = new LegalDocumentVersion;
        $version->setTranslation('content', 'ar', 'نص عربي');

        $this->assertSame('نص عربي', $version->getTranslation('content', 'en'));

        $version->setTranslation('content', 'en', 'English text');

        $this->assertSame('English text', $version->getTranslation('content', 'en'));
    }
}
