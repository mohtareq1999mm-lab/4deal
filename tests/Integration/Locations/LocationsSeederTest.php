<?php

namespace Tests\Integration\Locations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Locations\Database\Seeders\LocationsSeeder;
use Modules\Locations\Models\Location;
use Tests\TestCase;

class LocationsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e2_07_07_seeder_adds_27_governorates_with_areas(): void
    {
        $this->seed(LocationsSeeder::class);

        $governorates = Location::whereNull('parent_id')->get();
        $this->assertCount(27, $governorates);

        foreach ($governorates as $governorate) {
            $areas = Location::where('parent_id', $governorate->id)->count();
            $this->assertTrue($areas >= 3 && $areas <= 6, "{$governorate->getTranslation('name', 'en')} has $areas areas");
            $this->assertNotSame('', $governorate->getTranslation('name', 'en', false));
        }
    }

    public function test_t_c_e2_07_07_seeder_can_run_again_without_duplicates(): void
    {
        $this->seed(LocationsSeeder::class);
        $total = Location::count();

        $this->seed(LocationsSeeder::class);

        $this->assertSame($total, Location::count());
    }
}
