<?php

namespace Modules\Subscriptions\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Subscriptions\Models\Package;

/**
 * @extends Factory<Package>
 */
class PackageFactory extends Factory
{
    protected $model = Package::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ['ar' => 'باقة '.fake()->unique()->numerify('####'), 'en' => 'Package '.fake()->unique()->numerify('####')],
            'price' => fake()->numberBetween(1, 5000),
            'ads_count' => fake()->numberBetween(1, 50),
            'period_days' => 30,
            'is_on_sale' => true,
            'home_page_slots' => 0,
            'top_of_category' => false,
            'related_ads' => false,
            'unlocked_category_ids' => [],
        ];
    }

    public function stopped(): static
    {
        return $this->state(['is_on_sale' => false]);
    }
}
