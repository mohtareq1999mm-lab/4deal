<?php

namespace Tests\Unit\Identity;

use Modules\Identity\Models\User;
use PHPUnit\Framework\TestCase;

class UserNumberMissingTest extends TestCase
{
    public function test_t_c_e1_01_20_number_missing_state(): void
    {
        $this->assertFalse((new User)->forceFill(['mobile' => null])->hasMobile());
        $this->assertFalse((new User)->forceFill(['mobile' => ''])->hasMobile());
    }

    public function test_t_c_e1_02_06_google_user_starts_number_missing(): void
    {
        $this->assertFalse((new User(['email' => 'g@example.com']))->hasMobile());
        $this->assertTrue((new User)->forceFill(['mobile' => '+201012345678'])->hasMobile());
    }
}
