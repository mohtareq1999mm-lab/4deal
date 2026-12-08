<?php

namespace Tests\Integration\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_builds_a_tree_with_fields_and_gallery_fields_and_is_safe_to_repeat(): void
    {
        Storage::fake('media');

        $this->seed(CatalogSeeder::class);
        $counts = [Category::count(), CategoryField::count(), CategoryFieldOption::count()];

        $this->assertCount(3, Category::whereNull('parent_id')->get());
        $this->assertGreaterThan(3, $counts[0]);
        $this->assertTrue(Category::whereIn('parent_id', Category::whereIn('parent_id', Category::whereNull('parent_id')->pluck('id'))->pluck('id'))->exists());
        $this->assertGreaterThan(0, $counts[2]);
        $this->assertSame(3, CategoryField::where('is_system', true)->count());

        foreach (Category::all() as $category) {
            Storage::disk('media')->assertExists($category->image_path);
        }

        $this->seed(CatalogSeeder::class);

        $this->assertSame($counts, [Category::count(), CategoryField::count(), CategoryFieldOption::count()]);
    }
}
