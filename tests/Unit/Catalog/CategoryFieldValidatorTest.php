<?php

namespace Tests\Unit\Catalog;

use Illuminate\Support\Facades\Validator;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryTree;
use Modules\Catalog\Services\MediaRules;
use Modules\Settings\Settings;
use Tests\TestCase;

class CategoryFieldValidatorTest extends TestCase
{
    /**
     * @param  array<int, list<array<string, mixed>>>  $own  Own fields by category id.
     * @param  array<int, list<int>>  $paths  Category ids from the main category down, by category id.
     */
    private function validator(array $own, array $paths = [10 => [10]]): CategoryFieldValidator
    {
        $tree = $this->createStub(CategoryTree::class);
        $tree->method('ownFields')->willReturn($own);
        $tree->method('path')->willReturnCallback(fn (int $id): array => array_map(fn (int $level): array => ['id' => $level], $paths[$id]));
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(fn (string $key) => ['default_max_images_per_ad' => 3, 'max_image_size_mb' => 5, 'default_max_videos_per_ad' => 1, 'max_video_size_mb' => 50][$key]);

        return new CategoryFieldValidator($tree, FieldTypeRegistry::discover(), new MediaRules($settings, $tree));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function field(int $id, string $type, array $extra = []): array
    {
        return $extra + ['id' => $id, 'field_type' => $type, 'is_required' => false, 'is_hidden' => false, 'is_system' => false, 'settings' => [], 'options' => []];
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<array<string, mixed>>
     */
    private function optionRows(array $options): array
    {
        return array_map(fn (array $option): array => $option + ['is_hidden' => false], $options);
    }

    private function category(int $id = 10): Category
    {
        return (new Category)->forceFill(['id' => $id]);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function passes(CategoryFieldValidator $validator, array $values, int $categoryId = 10): bool
    {
        return Validator::make(['values' => $values], $validator->rules($this->category($categoryId)))->passes();
    }

    public function test_t_c_e2_02_05_each_type_accepts_and_refuses_values(): void
    {
        $validator = $this->validator([10 => [
            $this->field(1, 'short_text'),
            $this->field(2, 'long_text'),
            $this->field(3, 'number', ['settings' => ['min' => 10, 'max' => 100, 'decimals' => 1]]),
            $this->field(4, 'single_choice', ['options' => $this->optionRows([['id' => 41, 'is_hidden' => false], ['id' => 42, 'is_hidden' => true]])]),
            $this->field(5, 'multi_choice', ['options' => $this->optionRows([['id' => 51], ['id' => 52], ['id' => 53, 'is_hidden' => true]])]),
            $this->field(6, 'boolean'),
            $this->field(7, 'date'),
            $this->field(8, 'images', ['settings' => ['max_files' => 2]]),
            $this->field(9, 'video', ['settings' => ['mode' => 'link']]),
        ]]);

        $accepted = [
            1 => str_repeat('a', 255), 2 => str_repeat('a', 5000), 3 => 10.5, 4 => 41, 5 => [51, 52], 6 => false, 7 => '2026-12-07',
            8 => [], 9 => ['https://youtu.be/dQw4w9WgXcQ'],
        ];
        $this->assertTrue($this->passes($validator, $accepted));

        $refused = [
            1 => str_repeat('a', 256), 2 => str_repeat('a', 5001), 3 => 9, 4 => 42, 5 => [51, 53], 6 => 'maybe', 7 => '07/12/2026',
            8 => ['a', 'b', 'c'], 9 => ['https://example.com/v'],
        ];

        foreach ($refused as $id => $value) {
            $this->assertFalse($this->passes($validator, [...$accepted, $id => $value]), "Field $id accepted a bad value.");
        }

        $this->assertFalse($this->passes($validator, [...$accepted, 3 => 101]));
        $this->assertFalse($this->passes($validator, [...$accepted, 3 => 20.55]));
        $this->assertFalse($this->passes($validator, [...$accepted, 3 => 'abc']));
        $this->assertFalse($this->passes($validator, [...$accepted, 5 => [51, 51]]));
        $this->assertFalse($this->passes($validator, [...$accepted, 4 => [41]]));
    }

    public function test_option_ids_of_another_field_and_wrong_shapes_are_refused(): void
    {
        $validator = $this->validator([10 => [
            $this->field(1, 'single_choice', ['options' => $this->optionRows([['id' => 41]])]),
            $this->field(2, 'single_choice', ['options' => $this->optionRows([['id' => 42]])]),
            $this->field(3, 'short_text'),
            $this->field(4, 'number'),
            $this->field(5, 'date'),
        ]]);

        $this->assertTrue($this->passes($validator, [1 => 41, 2 => 42]));
        $this->assertFalse($this->passes($validator, [1 => 42]));

        foreach ([3, 4, 5] as $id) {
            $this->assertFalse($this->passes($validator, [$id => ['x']]), "Field $id accepted an array.");
        }
    }

    public function test_number_decimals_default_to_two_and_min_zero_is_kept(): void
    {
        $validator = $this->validator([10 => [$this->field(1, 'number', ['settings' => ['decimals' => null, 'min' => 0]])]]);

        $this->assertTrue($this->passes($validator, [1 => 0]));
        $this->assertTrue($this->passes($validator, [1 => 20.55]));
        $this->assertFalse($this->passes($validator, [1 => '1.234']));
        $this->assertFalse($this->passes($validator, [1 => -1]));
    }

    public function test_boolean_accepts_one_and_zero_and_whitespace_is_no_value(): void
    {
        $validator = $this->validator([10 => [$this->field(1, 'boolean', ['is_required' => true]), $this->field(2, 'short_text', ['is_required' => true])]]);

        $this->assertTrue($this->passes($validator, [1 => '1', 2 => 'a']));
        $this->assertTrue($this->passes($validator, [1 => '0', 2 => 'a']));
        $this->assertSame([2], $validator->missingRequired($this->category(), [1 => '0', 2 => "  \n"]));
    }

    public function test_t_c_e2_06_02_values_keyed_by_field_id_survive_a_rename(): void
    {
        $values = [1 => 'x'];
        $before = $this->validator([10 => [$this->field(1, 'short_text', ['label' => ['ar' => 'قديم']])]]);
        $after = $this->validator([10 => [$this->field(1, 'short_text', ['label' => ['ar' => 'جديد']])]]);

        $this->assertSame(array_keys($before->rules($this->category())), array_keys($after->rules($this->category())));
        $this->assertSame(['values.1'], array_keys($after->rules($this->category())));
        $this->assertTrue($this->passes($after, $values));
    }

    public function test_t_c_e2_06_03_values_of_hidden_fields_are_ignored_not_refused(): void
    {
        $validator = $this->validator([10 => [$this->field(1, 'short_text', ['is_hidden' => true, 'is_required' => true]), $this->field(2, 'short_text')]]);
        $input = ['values' => [1 => str_repeat('a', 999), 2 => 'ok']];
        $check = Validator::make($input, $validator->rules($this->category()));

        $this->assertTrue($check->passes());
        $this->assertSame([2 => 'ok'], $check->validated()['values']);
        $this->assertSame([], $validator->missingRequired($this->category(), []));
    }

    public function test_t_c_e2_06_04_missing_required_lists_new_required_fields(): void
    {
        $validator = $this->validator([10 => [
            $this->field(1, 'short_text', ['is_required' => true]),
            $this->field(2, 'boolean', ['is_required' => true]),
            $this->field(3, 'multi_choice', ['is_required' => true]),
            $this->field(4, 'number', ['is_required' => true]),
            $this->field(5, 'short_text'),
        ]]);

        $this->assertSame([1, 3, 4], $validator->missingRequired($this->category(), [1 => '', 2 => false, 3 => [], 5 => null, 4 => null]));
        $this->assertSame([], $validator->missingRequired($this->category(), [1 => 'a', 2 => false, 3 => [1], 4 => 0]));
        $this->assertFalse($this->passes($validator, [2 => true]));
    }

    public function test_t_c_e2_06_05_making_a_field_required_applies_only_at_next_validation(): void
    {
        $old = ['values' => [1 => 'kept']];
        $optional = $this->validator([10 => [$this->field(1, 'short_text'), $this->field(2, 'short_text')]]);
        $required = $this->validator([10 => [$this->field(1, 'short_text'), $this->field(2, 'short_text', ['is_required' => true])]]);

        $this->assertSame([], $optional->missingRequired($this->category(), $old['values']));
        $this->assertTrue(Validator::make($old, $optional->rules($this->category()))->passes());
        $this->assertSame([2], $required->missingRequired($this->category(), $old['values']));
        $this->assertFalse(Validator::make($old, $required->rules($this->category()))->passes());
        $this->assertSame(['values.2' => ['required', 'string', 'max:255']], array_intersect_key($required->rules($this->category()), ['values.2' => 1]));
    }

    public function test_t_c_e2_06_09_values_of_fields_no_longer_inherited_after_a_move_are_kept_and_ignored(): void
    {
        $own = [1 => [$this->field(100, 'short_text', ['is_required' => true])], 2 => [$this->field(200, 'short_text')], 3 => []];
        $values = [100 => 'old parent value', 200 => 'x'];

        $before = $this->validator($own, [5 => [1, 5]]);
        $this->assertSame([], $before->missingRequired($this->category(5), $values));

        $after = $this->validator($own, [5 => [2, 5]]);
        $check = Validator::make(['values' => $values], $after->rules($this->category(5)));

        $this->assertTrue($check->passes());
        $this->assertSame([200 => 'x'], $check->validated()['values']);
        $this->assertSame(['values.200'], array_keys($after->rules($this->category(5))));
        $this->assertSame('old parent value', $values[100]);
    }

    public function test_t_c_e2_06_10_newly_inherited_required_fields_are_missing_after_a_move(): void
    {
        $own = [1 => [], 2 => [$this->field(200, 'short_text', ['is_required' => true]), $this->field(201, 'short_text')]];

        $this->assertSame([], $this->validator($own, [5 => [1, 5]])->missingRequired($this->category(5), []));
        $this->assertSame([200], $this->validator($own, [5 => [2, 5]])->missingRequired($this->category(5), [201 => 'a']));
    }

    public function test_the_gallery_rules_come_from_the_main_category_system_images_field(): void
    {
        $gallery = $this->field(900, 'images', ['is_system' => true, 'is_required' => true, 'settings' => ['max_files' => 4]]);
        $validator = $this->validator([1 => [$gallery]], [5 => [1, 5]]);

        $this->assertSame(['gallery' => ['required', 'array', 'max:4', 'min:1']], array_intersect_key($validator->galleryRules($this->category(5)), ['gallery' => 1]));
        $this->assertArrayNotHasKey('values.900', $validator->rules($this->category(5)));
    }
}
