<?php

namespace Tests\Unit\Identity;

use Modules\Identity\Support\MobileNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MobileNumberTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function cases(): array
    {
        return [
            'plain' => ['1012345678', '+201012345678'],
            'leading zero' => ['01012345678', '+201012345678'],
            'pasted +20' => ['+201112345678', '+201112345678'],
            'pasted +20 with zero' => ['+2001212345678', '+201212345678'],
            'pasted 0020' => ['00201512345678', '+201512345678'],
            'spaces and dashes' => [' 010 1234-5678 ', '+201012345678'],
            'bad prefix' => ['1312345678', null],
            'too short' => ['101234567', null],
            'too long' => ['10123456789', null],
            'letters' => ['10abc45678', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_t_c_e1_01_03_mobile_is_cleaned_to_canonical_form(string $input, ?string $expected): void
    {
        $this->assertSame($expected, MobileNumber::normalize($input));
    }
}
