<?php

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Models\LegalDocument;

class LegalDocumentSeeder extends Seeder
{
    /**
     * Publish version 1 of Terms and Privacy. Placeholder text until legal supplies the final wording.
     */
    public function run(): void
    {
        $titles = [
            'terms' => ['ar' => 'شروط الاستخدام', 'en' => 'Terms of Use'],
            'privacy' => ['ar' => 'سياسة الخصوصية', 'en' => 'Privacy Policy'],
        ];

        foreach ($titles as $type => $content) {
            $version = LegalDocument::firstOrCreate(['type' => $type])->versions()->firstOrNew(['number' => 1]);

            if (! $version->exists) {
                $version->fill(['status' => 'published', 'published_at' => now()])->setTranslations('content', $content)->save();
            }
        }
    }
}
