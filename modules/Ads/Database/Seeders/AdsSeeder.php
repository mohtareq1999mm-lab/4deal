<?php

namespace Modules\Ads\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;

/**
 * SAMPLE DATA. One ad per status (and a second live one) for a sample user, in existing leaf categories and areas, so
 * the review queue and the owner screens have something to show. Never in production: `DatabaseSeeder` calls it only
 * outside production. Needs the Locations and Catalog sample data; with none, the factory makes its own. Safe to run
 * again: nothing happens once any ad exists.
 */
class AdsSeeder extends Seeder
{
    public function run(): void
    {
        if (Ad::query()->exists()) {
            return;
        }

        $owner = User::query()->where('email', 'user@4deal.test')->first() ?? User::factory()->create();
        $categories = Category::query()->whereNotIn('id', Category::query()->whereNotNull('parent_id')->select('parent_id'))->pluck('id');
        $areas = Location::query()->whereNotNull('parent_id')->pluck('id');

        foreach (['pending', 'live', 'live', 'paused', 'rejected', 'expired', 'suspended'] as $state) {
            Ad::factory()->{$state}()->create(array_filter([
                'user_id' => $owner->id,
                'category_id' => $categories->isEmpty() ? null : $categories->random(),
                'area_id' => $areas->isEmpty() ? null : $areas->random(),
            ]));
        }
    }
}
