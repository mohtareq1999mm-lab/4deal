<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;

/**
 * @extends Factory<CategoryFieldOption>
 */
class CategoryFieldOptionFactory extends Factory
{
    protected $model = CategoryFieldOption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_field_id' => CategoryField::factory()->ofType('single_choice'),
            'name' => ['ar' => 'خيار '.fake()->unique()->numerify('####'), 'en' => 'Option '.fake()->unique()->numerify('####')],
            'position' => 0,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['hidden_at' => now()]);
    }
}
