<?php

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Models\StaticPage;

class StaticPageSeeder extends Seeder
{
    /**
     * The three fixed pages (the migration creates them too; this repairs a database where one is missing).
     */
    public function run(): void
    {
        foreach (StaticPage::KEYS as $key) {
            StaticPage::firstOrCreate(['key' => $key]);
        }
    }
}
