<?php

namespace Modules\Ads\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Catalog\Models\Category;

/**
 * @extends Factory<AdRevision>
 */
class AdRevisionFactory extends Factory
{
    protected $model = AdRevision::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ad_id' => Ad::factory()->live(),
            'type' => 'edit',
            'status' => 'open',
            'payload' => ['title' => 'عنوان جديد '.fake()->numerify('###')],
            'category_id' => Category::factory(),
            'submitted_at' => now(),
        ];
    }
}
