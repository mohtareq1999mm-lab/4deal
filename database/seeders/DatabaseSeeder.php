<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Admin\Database\Seeders\AdminSeeder;
use Modules\Audit\Database\Seeders\AuditSeeder;
use Modules\Authorization\Database\Seeders\AuthorizationSeeder;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Identity\Database\Seeders\IdentitySeeder;
use Modules\Locations\Database\Seeders\LocationsSeeder;
use Modules\Settings\Database\Seeders\SettingsSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AuthorizationSeeder::class,
            SettingsSeeder::class,
            AdminSeeder::class,
            IdentitySeeder::class,
            AuditSeeder::class,
            LocationsSeeder::class,
            CatalogSeeder::class,
        ]);
    }
}
