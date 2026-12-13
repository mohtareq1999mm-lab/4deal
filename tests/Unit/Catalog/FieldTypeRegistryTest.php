<?php

namespace Tests\Unit\Catalog;

use InvalidArgumentException;
use LogicException;
use Modules\Catalog\FieldTypes\BaseFieldType;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\FieldTypes\Number;
use Modules\Catalog\Services\MediaRules;
use PHPUnit\Framework\TestCase;

class FieldTypeRegistryTest extends TestCase
{
    public function test_t_c_e2_02_04_a_new_type_needs_only_a_row_and_a_class(): void
    {
        $slider = new class extends BaseFieldType
        {
            public function key(): string
            {
                return 'slider';
            }

            public function valueRules(string $attribute, array $settings, array $optionIds, MediaRules $media): array
            {
                return [$attribute => ['integer']];
            }
        };

        $registry = new FieldTypeRegistry([Number::class, $slider::class]);

        $this->assertSame('slider', $registry->get('slider')->key());
        $this->assertFalse($registry->get('slider')->canBeFiltered());
        $this->assertSame(['min', 'max', 'decimals'], $registry->get('number')->settings());
    }

    public function test_an_unknown_key_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FieldTypeRegistry([]))->get('missing');
    }

    public function test_two_classes_with_the_same_key_are_refused(): void
    {
        $this->expectException(LogicException::class);

        new FieldTypeRegistry([Number::class, Number::class]);
    }

    /**
     * D19 and D20: settings each type accepts, whether it can be filterable, whether it has options.
     */
    public function test_every_type_matches_the_spec_table(): void
    {
        $expected = [
            'short_text' => [[], false, false],
            'long_text' => [[], false, false],
            'number' => [['min', 'max', 'decimals'], true, false],
            'single_choice' => [[], true, true],
            'multi_choice' => [[], true, true],
            'boolean' => [[], true, false],
            'date' => [[], false, false],
            'images' => [['max_files', 'max_size_mb'], false, false],
            'video' => [['mode', 'max_files', 'max_size_mb'], false, false],
        ];
        $registry = FieldTypeRegistry::discover();

        foreach ($expected as $key => [$settings, $filterable, $hasOptions]) {
            $type = $registry->get($key);
            $this->assertSame($settings, $type->settings(), $key);
            $this->assertSame($filterable, $type->canBeFiltered(), $key);
            $this->assertSame($hasOptions, $type->hasOptions(), $key);
        }
    }

    public function test_discovery_finds_the_nine_classes(): void
    {
        $this->assertEqualsCanonicalizing(
            ['short_text', 'long_text', 'number', 'single_choice', 'multi_choice', 'boolean', 'date', 'images', 'video'],
            FieldTypeRegistry::discover()->keys(),
        );
    }
}
