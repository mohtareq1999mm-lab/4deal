<?php

namespace Modules\Admin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    protected $model = Admin::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'Password#12345',
            'status' => AdminStatus::Active,
        ];
    }

    public function deactivated(): static
    {
        return $this->state(['status' => AdminStatus::Deactivated]);
    }
}
