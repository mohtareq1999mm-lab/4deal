<?php

namespace Tests\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;
use Modules\Catalog\Models\FieldType;
use Tests\TestCase;

class FieldTypeLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e2_02_03_every_type_row_has_a_class_and_every_class_a_row(): void
    {
        $rows = FieldType::query()->pluck('key')->all();
        $classes = app(FieldTypeRegistry::class)->keys();

        $this->assertSame([], array_values(array_diff($rows, $classes)), 'field_types rows without a class.');
        $this->assertSame([], array_values(array_diff($classes, $rows)), 'FieldType classes without a field_types row.');
        $this->assertCount(9, $classes);
    }
}
