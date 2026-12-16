<?php

namespace Tests\Unit\Payments;

use Illuminate\Support\Str;
use Modules\Payments\Support\PaymentMethod;
use PHPUnit\Framework\TestCase;

class PaymentMethodTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function input(): array
    {
        return [
            'type' => 'manual',
            'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'],
            'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'],
            'account_number' => '01000000000',
            'enabled' => true,
        ];
    }

    public function test_a_missing_id_is_made_and_a_given_id_is_kept(): void
    {
        $made = PaymentMethod::fromArray($this->input());
        $kept = PaymentMethod::fromArray(['id' => $made->id] + $this->input());

        $this->assertTrue(Str::isUuid($made->id));
        $this->assertSame($made->id, $kept->id);
    }

    public function test_the_array_round_trip_keeps_every_field(): void
    {
        $method = PaymentMethod::fromArray($this->input());

        $this->assertEquals($method, PaymentMethod::fromArray($method->toArray()));
        $this->assertSame(['id', 'type', 'name', 'instructions', 'account_number', 'enabled'], array_keys($method->toArray()));
    }

    public function test_the_text_follows_the_language_and_falls_back_to_arabic(): void
    {
        $method = PaymentMethod::fromArray(['name' => ['ar' => 'عربي'], 'instructions' => ['ar' => 'تعليمات', 'en' => ''], 'enabled' => false] + $this->input());

        $this->assertSame('عربي', $method->forLanguage('en')['name']);
        $this->assertSame('تعليمات', $method->forLanguage('en')['instructions']);
        $this->assertSame('Vodafone Cash', PaymentMethod::fromArray($this->input())->forLanguage('en')['name']);
        $this->assertArrayNotHasKey('enabled', $method->forLanguage('ar'));
    }
}
