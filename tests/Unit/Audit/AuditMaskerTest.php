<?php

namespace Tests\Unit\Audit;

use Modules\Audit\Support\AuditMasker;
use PHPUnit\Framework\TestCase;

class AuditMaskerTest extends TestCase
{
    public function test_t_c_e1_05_04_secrets_never_stored_and_email_mobile_masked(): void
    {
        $masked = (new AuditMasker)->mask([
            'email' => 'ahmed@gmail.com',
            'mobile' => '01012345678',
            'password' => 'secret123',
            'verification_code' => '123456',
            'refresh_token' => 'abc',
            'backup_codes' => ['1', '2'],
            'name' => 'Ahmed',
            'nested' => ['phone' => '01099999999', 'api_secret' => 'x'],
        ]);

        $this->assertSame('a***@gmail.com', $masked['email']);
        $this->assertSame('010******78', $masked['mobile']);
        $this->assertSame('Ahmed', $masked['name']);
        $this->assertSame('010******99', $masked['nested']['phone']);
        foreach (['password', 'verification_code', 'refresh_token', 'backup_codes'] as $secret) {
            $this->assertArrayNotHasKey($secret, $masked);
        }
        $this->assertArrayNotHasKey('api_secret', $masked['nested']);
        $this->assertStringNotContainsString('secret123', json_encode($masked));
    }

    public function test_setting_values_are_masked_by_setting_key(): void
    {
        $masker = new AuditMasker;

        $this->assertSame('s***@4deal.test', $masker->mask(['key' => 'support_email', 'value' => 'sales@4deal.test'])['value']);
        $this->assertSame('+20********78', $masker->mask(['key' => 'support_whatsapp', 'value' => '+201012345678'])['value']);
        $this->assertSame(24, $masker->mask(['key' => 'top_of_category_hours', 'value' => 24])['value']);
    }
}
