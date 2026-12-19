<?php

namespace Modules\Coupons\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Coupons\Models\Partner;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Partner '.fake()->unique()->numerify('#####'),
            'contact_name' => fake()->name(),
            'phone' => '+2010'.fake()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'note' => null,
            'is_hidden' => false,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }
}
