<?php

namespace Tests\Unit\Catalog;

use Illuminate\Support\Facades\Validator;
use Modules\Catalog\FieldTypes\Number;
use Modules\Catalog\FieldTypes\ShortText;
use Modules\Catalog\FieldTypes\SingleChoice;
use Modules\Catalog\FieldTypes\YesNo;
use Tests\TestCase;

class NumberSettingsRulesTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $settings
     */
    private function passes(array $settings): bool
    {
        return ! Validator::make($settings, (new Number)->settingsRules())->fails();
    }

    public function test_t_c_e2_03_09_number_settings_accept_min_max_and_decimals_from_0_to_2(): void
    {
        $this->assertTrue($this->passes([]));
        $this->assertTrue($this->passes(['min' => 0, 'max' => 10, 'decimals' => 2]));
        $this->assertTrue($this->passes(['min' => 5, 'max' => 5, 'decimals' => 0]));
        $this->assertTrue($this->passes(['max' => -3]));
        $this->assertTrue($this->passes(['min' => '1.5', 'max' => '2.5']));
    }

    public function test_t_c_e2_03_09_number_settings_refuse_min_above_max_and_bad_decimals(): void
    {
        $this->assertFalse($this->passes(['min' => 10, 'max' => 5]));
        $this->assertFalse($this->passes(['decimals' => 3]));
        $this->assertFalse($this->passes(['decimals' => -1]));
        $this->assertFalse($this->passes(['decimals' => 1.5]));
        $this->assertFalse($this->passes(['min' => 'abc']));
    }

    public function test_only_number_choice_and_yes_no_types_can_be_filtered(): void
    {
        $this->assertTrue((new Number)->canBeFiltered());
        $this->assertTrue((new SingleChoice)->canBeFiltered());
        $this->assertTrue((new YesNo)->canBeFiltered());
        $this->assertFalse((new ShortText)->canBeFiltered());
        $this->assertSame([], (new ShortText)->settingsRules());
    }
}
