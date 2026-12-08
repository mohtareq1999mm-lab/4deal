<?php

namespace Tests\Unit\Support;

use Tests\TestCase;

class MediaStorageConfigTest extends TestCase
{
    /**
     * Evaluates config/filesystems.php with the switch set to the given value.
     *
     * @return array<string, array<string, mixed>>
     */
    private function disksWithSwitch(string $value): array
    {
        $_ENV['MEDIA_USE_R2'] = $_SERVER['MEDIA_USE_R2'] = $value;

        try {
            return (require config_path('filesystems.php'))['disks'];
        } finally {
            unset($_ENV['MEDIA_USE_R2'], $_SERVER['MEDIA_USE_R2']);
        }
    }

    public function test_switch_false_media_is_public_local_and_private_is_local(): void
    {
        $disks = $this->disksWithSwitch('false');

        $this->assertSame('local', $disks['media']['driver']);
        $this->assertSame('public', $disks['media']['visibility']);
        $this->assertSame('local', $disks['private']['driver']);
        $this->assertSame($disks['local']['root'], $disks['private']['root']);
        $this->assertFalse($disks['private']['serve']);
        $this->assertArrayNotHasKey('url', $disks['private']);
    }

    public function test_switch_true_media_and_private_use_r2_s3_config(): void
    {
        $disks = $this->disksWithSwitch('true');

        foreach (['media', 'private'] as $name) {
            $this->assertSame('s3', $disks[$name]['driver']);
            $this->assertSame('auto', $disks[$name]['region']);
            $this->assertTrue($disks[$name]['use_path_style_endpoint']);
        }
        $this->assertSame($disks['r2'], $disks['media']);
        $this->assertSame($disks['r2_private'], $disks['private']);
        $this->assertArrayHasKey('url', $disks['media']);
        $this->assertSame('private', $disks['private']['visibility']);
        $this->assertArrayNotHasKey('url', $disks['private']);
    }
}
