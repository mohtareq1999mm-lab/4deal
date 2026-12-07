<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\FieldType;

/**
 * @extends Factory<CategoryField>
 */
class CategoryFieldFactory extends Factory
{
    protected $model = CategoryField::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'field_type_id' => FieldType::query()->where('key', 'short_text')->value('id'),
            'label' => ['ar' => 'حقل '.fake()->unique()->numerify('####'), 'en' => 'Field '.fake()->unique()->numerify('####')],
            'position' => 0,
        ];
    }

    public function ofType(string $key): static
    {
        return $this->state(['field_type_id' => FieldType::query()->where('key', $key)->value('id')]);
    }

    public function hidden(): static
    {
        return $this->state(['hidden_at' => now()]);
    }

    public function system(): static
    {
        return $this->state(['is_system' => true]);
    }
}
