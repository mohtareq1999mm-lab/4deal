<?php

namespace Tests\Integration\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Catalog\Models\FieldType;
use Tests\TestCase;

class FieldTypeTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e2_02_01_field_types_table_holds_keys_only(): void
    {
        $this->assertSame(['id', 'key', 'created_at', 'updated_at'], Schema::getColumnListing('field_types'));
    }

    public function test_t_c_e2_02_02_the_nine_first_types_are_seeded(): void
    {
        $this->assertSame(
            ['short_text', 'long_text', 'number', 'single_choice', 'multi_choice', 'boolean', 'date', 'images', 'video'],
            FieldType::query()->orderBy('id')->pluck('key')->all(),
        );
    }
}
