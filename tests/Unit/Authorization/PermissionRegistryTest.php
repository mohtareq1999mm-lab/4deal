<?php

namespace Tests\Unit\Authorization;

use Modules\Authorization\PermissionRegistry;
use Tests\TestCase;

class PermissionRegistryTest extends TestCase
{
    public function test_t_c_e1_04_01_permission_names_follow_resource_action(): void
    {
        $all = (new PermissionRegistry)->all();

        $this->assertContains('roles.manage', $all);
        $this->assertSame($all, array_values(array_unique($all)));

        foreach ($all as $name) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $name);
        }
    }
}
