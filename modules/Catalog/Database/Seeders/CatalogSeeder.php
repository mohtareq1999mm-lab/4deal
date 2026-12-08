<?php

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Models\FieldType;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;

/**
 * SAMPLE DATA. A small Arabic and English category tree (one branch has three levels) with fields of several types
 * and options, so the panel and the app have something to show. Each category gets its own tiny generated PNG on the
 * `media` disk. Safe to run again: a category, field or option that exists (same Arabic text under the same parent)
 * is left as it is. Labels are kept unique across the tree, as the label rule requires.
 */
class CatalogSeeder extends Seeder
{
    /** A 1x1 grey PNG. */
    private const PLACEHOLDER_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /**
     * Category: [slug, [ar, en], children, fields]. Field: [type, [ar, en], required, settings, options as [ar, en]].
     *
     * @var list<array<string, mixed>>
     */
    private const TREE = [
        [
            'slug' => 'electronics', 'name' => ['الإلكترونيات', 'Electronics'],
            'fields' => [
                ['single_choice', ['الحالة', 'Condition'], true, [], [['جديد', 'New'], ['مستعمل', 'Used']]],
                ['boolean', ['الضمان', 'Warranty'], false, [], []],
            ],
            'children' => [
                [
                    'slug' => 'phones', 'name' => ['الهواتف المحمولة', 'Mobile phones'],
                    'fields' => [
                        ['single_choice', ['الماركة', 'Brand'], true, [], [['سامسونج', 'Samsung'], ['آبل', 'Apple'], ['شاومي', 'Xiaomi']]],
                        ['number', ['سعة التخزين بالجيجابايت', 'Storage in GB'], false, ['min' => 8, 'max' => 2048, 'decimals' => 0], []],
                    ],
                ],
                [
                    'slug' => 'computers', 'name' => ['الكمبيوتر', 'Computers'],
                    'fields' => [
                        ['number', ['الذاكرة بالجيجابايت', 'Memory in GB'], false, ['min' => 1, 'max' => 512, 'decimals' => 0], []],
                    ],
                ],
            ],
        ],
        [
            'slug' => 'vehicles', 'name' => ['المركبات', 'Vehicles'],
            'fields' => [
                ['number', ['سنة الصنع', 'Model year'], true, ['min' => 1980, 'max' => 2100, 'decimals' => 0], []],
                ['long_text', ['وصف المركبة', 'Vehicle description'], false, [], []],
            ],
            'children' => [
                [
                    'slug' => 'cars', 'name' => ['السيارات', 'Cars'],
                    'fields' => [
                        ['single_choice', ['ناقل الحركة', 'Transmission'], true, [], [['أوتوماتيك', 'Automatic'], ['يدوي', 'Manual']]],
                        ['multi_choice', ['المميزات', 'Features'], false, [], [['فتحة سقف', 'Sunroof'], ['كاميرا خلفية', 'Rear camera'], ['مثبت سرعة', 'Cruise control']]],
                    ],
                    'children' => [
                        [
                            'slug' => 'sedans', 'name' => ['سيارات سيدان', 'Sedans'],
                            'fields' => [
                                ['date', ['تاريخ آخر فحص', 'Last inspection date'], false, [], []],
                            ],
                        ],
                        ['slug' => 'suvs', 'name' => ['سيارات دفع رباعي', 'SUVs']],
                    ],
                ],
                ['slug' => 'motorcycles', 'name' => ['الدراجات النارية', 'Motorcycles']],
            ],
        ],
        [
            'slug' => 'real-estate', 'name' => ['العقارات', 'Real estate'],
            'fields' => [
                ['short_text', ['عنوان العقار', 'Property address'], true, [], []],
                ['number', ['المساحة بالمتر المربع', 'Area in square metres'], true, ['min' => 10, 'max' => 100000, 'decimals' => 0], []],
                ['video', ['فيديو العقار', 'Property video'], false, [], []],
            ],
            'children' => [
                ['slug' => 'apartments-sale', 'name' => ['شقق للبيع', 'Apartments for sale']],
                ['slug' => 'apartments-rent', 'name' => ['شقق للإيجار', 'Apartments for rent']],
            ],
        ],
    ];

    public function run(CategoryService $categories, CategoryTree $tree): void
    {
        DB::transaction(function () use ($categories): void {
            $this->seedLevel(self::TREE, null, $categories);
        });

        $tree->forget();
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function seedLevel(array $nodes, ?Category $parent, CategoryService $categories): void
    {
        foreach ($nodes as $position => $node) {
            $category = Category::where('parent_id', $parent?->id)->where('name->ar', $node['name'][0])->first()
                ?? Category::create([
                    'parent_id' => $parent?->id,
                    'name' => ['ar' => $node['name'][0], 'en' => $node['name'][1]],
                    'image_path' => $this->placeholderImage($node['slug']),
                    'position' => $position,
                ]);

            if ($parent === null) {
                $categories->ensureGalleryField(null, $category);
            }

            foreach ($node['fields'] ?? [] as $fieldPosition => $field) {
                $this->seedField($category, $field, $fieldPosition + 1);
            }

            $this->seedLevel($node['children'] ?? [], $category, $categories);
        }
    }

    /**
     * @param  array{0: string, 1: array{0: string, 1: string}, 2: bool, 3: array<string, mixed>, 4: list<array{0: string, 1: string}>}  $definition
     */
    private function seedField(Category $category, array $definition, int $position): void
    {
        [$typeKey, $label, $isRequired, $settings, $options] = $definition;

        $field = CategoryField::where('category_id', $category->id)->where('label->ar', $label[0])->first()
            ?? CategoryField::create([
                'category_id' => $category->id,
                'field_type_id' => FieldType::where('key', $typeKey)->value('id'),
                'label' => ['ar' => $label[0], 'en' => $label[1]],
                'is_required' => $isRequired,
                'settings' => $settings === [] ? null : $settings,
                'position' => $position,
            ]);

        foreach ($options as $optionPosition => $option) {
            if (! CategoryFieldOption::where('category_field_id', $field->id)->where('name->ar', $option[0])->exists()) {
                CategoryFieldOption::create([
                    'category_field_id' => $field->id,
                    'name' => ['ar' => $option[0], 'en' => $option[1]],
                    'position' => $optionPosition,
                ]);
            }
        }
    }

    private function placeholderImage(string $slug): string
    {
        $path = "categories/sample-$slug.png";
        Storage::disk('media')->put($path, (string) base64_decode(self::PLACEHOLDER_PNG));

        return $path;
    }
}
