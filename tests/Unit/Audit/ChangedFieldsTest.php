<?php

namespace Tests\Unit\Audit;

use Modules\Audit\Support\ChangedFields;
use PHPUnit\Framework\TestCase;

class ChangedFieldsTest extends TestCase
{
    public function test_only_changed_fields_are_kept_with_old_and_new_values(): void
    {
        $before = ['name' => ['ar' => 'احتيال', 'en' => 'Fraud'], 'position' => 1, 'is_active' => true];
        $after = ['name' => ['en' => 'Fraud', 'ar' => 'احتيال'], 'position' => 2, 'is_active' => true];

        // Loose by default: JSON key order (MySQL reorders it) is not a change.
        $this->assertSame([['position' => 1], ['position' => 2]], ChangedFields::between($before, $after));
        $this->assertSame([[], []], ChangedFields::between($before, $before));
    }

    public function test_strict_compares_type_and_value(): void
    {
        $before = ['phone' => '010', 'note' => null];
        $after = ['phone' => '10', 'note' => ''];

        $this->assertSame([[], []], ChangedFields::between(['phone' => '010'], ['phone' => '010'], strict: true));
        $this->assertSame([$before, $after], ChangedFields::between($before, $after, strict: true));
        $this->assertSame([[], []], ChangedFields::between($before, $after));
    }
}
