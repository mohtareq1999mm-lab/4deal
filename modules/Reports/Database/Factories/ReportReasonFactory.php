<?php

namespace Modules\Reports\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Reports\Models\ReportReason;

/**
 * @extends Factory<ReportReason>
 */
class ReportReasonFactory extends Factory
{
    protected $model = ReportReason::class;

    public function definition(): array
    {
        return [
            'name' => ['ar' => 'احتيال', 'en' => 'Fraud'],
            'position' => fake()->numberBetween(1, 100),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
