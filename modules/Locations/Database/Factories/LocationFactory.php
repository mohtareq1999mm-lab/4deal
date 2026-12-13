<?php

namespace Modules\Locations\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Locations\Models\Location;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ['ar' => 'محافظة '.fake()->unique()->numerify('####'), 'en' => 'Governorate '.fake()->unique()->numerify('####')],
            'position' => 0,
        ];
    }

    public function areaOf(Location $governorate): static
    {
        return $this->state(['parent_id' => $governorate->id]);
    }

    public function hidden(): static
    {
        return $this->state(['hidden_at' => now()]);
    }
}
