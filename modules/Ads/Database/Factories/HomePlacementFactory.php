<?php

namespace Modules\Ads\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\HomePlacement;

/**
 * An Admin override placement on a live ad for the next five hours.
 *
 * @extends Factory<HomePlacement>
 */
class HomePlacementFactory extends Factory
{
    protected $model = HomePlacement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ad_id' => Ad::factory()->live(),
            'starts_at' => now()->startOfHour(),
            'ends_at' => now()->startOfHour()->addHours(5),
            'is_override' => true,
        ];
    }
}
