<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Admin\Database\Seeders\AdminSeeder;
use Modules\Ads\Database\Seeders\AdsSeeder;
use Modules\Audit\Database\Seeders\AuditSeeder;
use Modules\Authorization\Database\Seeders\AuthorizationSeeder;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Identity\Database\Seeders\IdentitySeeder;
use Modules\Locations\Database\Seeders\LocationsSeeder;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Database\Seeders\SettingsSeeder;
use Modules\Settings\Database\Seeders\StaticPageSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Reference data runs everywhere. Sample data (known passwords, fake contact details, demo users and catalog)
     * runs only outside production. Production gets its permissions from `permissions:sync` and its first admin from
     * `admin:create-first`.
     */
    public function run(): void
    {
        $this->call([
            LegalDocumentSeeder::class,
            LocationsSeeder::class,
        ]);

        if (app()->isProduction()) {
            return;
        }

        $this->call([
            AuthorizationSeeder::class,
            SettingsSeeder::class,
            StaticPageSeeder::class,
            // AdminSeeder::class,
            IdentitySeeder::class,
            AuditSeeder::class,
            CatalogSeeder::class,
            AdsSeeder::class,
        ]);
    }
}
