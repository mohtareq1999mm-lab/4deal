<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Category;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ['ar' => 'قسم '.fake()->unique()->numerify('####'), 'en' => 'Category '.fake()->unique()->numerify('####')],
            'image_path' => 'categories/'.fake()->uuid().'.jpg',
            'position' => 0,
        ];
    }

    public function childOf(Category $parent): static
    {
        return $this->state(['parent_id' => $parent->id]);
    }

    public function hidden(): static
    {
        return $this->state(['hidden_at' => now()]);
    }
}
