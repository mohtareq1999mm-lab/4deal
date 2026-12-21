<?php

namespace Modules\Authorization\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Authorization\Services\PermissionService;
use Spatie\Permission\Models\Role;

class AuthorizationSeeder extends Seeder
{
    public function run(PermissionService $permissions): void
    {
        $permissions->sync();

        $roles = [
            'مراجع إعلانات' => ['users.view', 'settings.view', 'ads.review', 'ads.suspend', 'reviews.moderate', 'reports.handle'],
            'مسؤول مدفوعات' => ['settings.view', 'settings.update_payment_methods', 'payments.view', 'payments.approve', 'payments.reject', 'coupons.view', 'coupons.manage'],
            'مدير محتوى' => ['settings.view', 'legal.edit', 'legal.publish', 'home.edit', 'pages.edit', 'pages.publish'],
            'خدمة عملاء' => ['users.view', 'users.suspend', 'users.activate', 'users.release_mobile'],
            'مدير العمليات' => [
                'roles.manage',
                'admins.view',
                'admins.invite',
                'admins.assign_roles',
                'users.view',
                'users.suspend',
                'users.activate',
                'audit.view',
                'settings.view',
            ],
        ];

        foreach ($roles as $name => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'admin']);
            $role->syncPermissions($rolePermissions);
        }
    }
}
