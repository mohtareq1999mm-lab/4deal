<?php

namespace Tests\Integration\Ads;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Database\Seeders\AdsSeeder;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Catalog\Models\Category;
use Modules\Locations\Database\Seeders\LocationsSeeder;
use Tests\TestCase;

class AdsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_valid_sample_ads_in_leaf_categories_and_is_safe_to_repeat(): void
    {
        Storage::fake('media');
        $this->seed([LocationsSeeder::class, CatalogSeeder::class, AdsSeeder::class]);

        $count = Ad::count();

        $this->assertGreaterThan(0, $count);
        $this->assertEqualsCanonicalizing(
            array_map(fn (AdStatus $status) => $status->value, [AdStatus::Pending, AdStatus::Live, AdStatus::Paused, AdStatus::Rejected, AdStatus::Expired, AdStatus::Suspended]),
            Ad::pluck('status')->map(fn (AdStatus $status) => $status->value)->unique()->values()->all(),
        );

        foreach (Ad::all() as $ad) {
            $this->assertFalse(Category::where('parent_id', $ad->category_id)->exists(), 'sample ads sit in leaf categories');
            $this->assertNotNull($ad->area->parent_id, 'sample ads sit in areas');
            $this->assertTrue($ad->show_phone || $ad->show_whatsapp);
        }

        $this->seed(AdsSeeder::class);

        $this->assertSame($count, Ad::count());
    }

    public function test_root_seeder_never_runs_it_in_production(): void
    {
        $this->assertSame(0, Ad::count());
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->run();

        $this->assertSame(0, Ad::count());
    }
}
