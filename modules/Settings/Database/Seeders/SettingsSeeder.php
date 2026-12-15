<?php

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\Setting;
use Modules\Settings\Settings;

class SettingsSeeder extends Seeder
{
    public function run(Settings $settings): void
    {
        $this->call(LegalDocumentSeeder::class);

        $terms = LegalDocument::where('type', 'terms')->first();

        if ($terms && ! $terms->versions()->where('status', 'draft')->exists()) {
            $nextNumber = (int) $terms->versions()->max('number') + 1;
            $terms->versions()->create([
                'number' => $nextNumber,
                'status' => 'draft',
                'content' => [
                    'ar' => implode("\n\n", [
                        "1. التعريفات\nيُقصد بـ«المنصة» موقع 4DEAL وتطبيقاته، ويُقصد بـ«المستخدم» كل من ينشئ حسابًا أو يتصفح المنصة.",
                        "2. إنشاء الحساب\nيلتزم المستخدم بتقديم بيانات صحيحة، ويكون مسؤولًا عن سرية كلمة المرور وعن كل نشاط يتم من خلال حسابه.",
                        "3. نشر الإعلانات\nيجب أن يكون الإعلان حقيقيًا ومطابقًا للتصنيف المختار، وتحتفظ المنصة بحق مراجعة الإعلانات ورفضها أو إيقافها وفق السياسات المعلنة.",
                        "4. المدفوعات\nتتم المدفوعات عبر وسائل الدفع المعتمدة، ولا تُفعَّل الباقة إلا بعد اعتماد الدفع من الإدارة.",
                    ]),
                    'en' => implode("\n\n", [
                        "1. Definitions\n\"Platform\" refers to the 4DEAL website and its applications, and \"User\" refers to anyone who creates an account or browses the Platform.",
                        "2. Account Creation\nThe User undertakes to provide accurate information and is responsible for maintaining password confidentiality and all activity under their account.",
                        "3. Publishing Ads\nEach advertisement must be genuine and match the selected category. The Platform reserves the right to review, reject, or suspend ads in accordance with published policies.",
                        "4. Payments\nPayments are made through approved payment methods, and a package is activated only after payment approval by management.",
                    ]),
                ],
            ]);
        }

        $defaults = [
            'support_email' => 'support@4deal.test',
            'support_whatsapp' => '+201001234567',
            'free_ad_slots' => 2,
            'free_ad_duration_days' => 10,
            'free_allowance_renews_monthly' => true,
            'payment_methods' => [
                ['name' => 'فودافون كاش', 'details' => '01001234567', 'enabled' => true],
                ['name' => 'أورنج كاش', 'details' => '01201234567', 'enabled' => false],
                ['name' => 'اتصالات كاش', 'details' => '01101234567', 'enabled' => true],
                ['name' => 'InstaPay', 'details' => 'حوّل المبلغ على عنوان InstaPay ثم ارفع صورة الإيصال.', 'enabled' => true],
            ],
        ];

        foreach ($defaults as $key => $value) {
            if (! Setting::where('key', $key)->exists()) {
                $settings->set($key, $value);
            }
        }
    }
}
