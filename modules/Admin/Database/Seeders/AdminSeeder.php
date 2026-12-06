<?php

namespace Modules\Admin\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminBackupCode;
use Modules\Authorization\Services\RoleService;
use Spatie\Permission\Models\Role;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = Admin::firstOrNew(['email' => 'super@4deal.test']);
        $superAdmin->forceFill([
            'name' => 'أحمد السعدون',
            'password' => 'Password#12345',
            'status' => AdminStatus::Active,
            'must_change_password' => false,
        ])->save();

        $superRole = Role::where('name', RoleService::SUPER_ADMIN)->where('guard_name', 'admin')->first();
        if ($superRole) {
            $superAdmin->syncRoles([$superRole]);
        }

        if (AdminBackupCode::where('admin_id', $superAdmin->id)->count() === 0) {
            foreach (range(1, 8) as $index) {
                $plain = sprintf('BACKUP%04d', $index);
                AdminBackupCode::create([
                    'admin_id' => $superAdmin->id,
                    'code_hash' => AdminBackupCode::hash($plain),
                ]);
            }
        }

        $supportRole = Role::where('name', 'خدمة عملاء')->where('guard_name', 'admin')->first();
        $contentRole = Role::where('name', 'مدير محتوى')->where('guard_name', 'admin')->first();

        $supportAdmin = Admin::firstOrNew(['email' => 'support@4deal.test']);
        $supportAdmin->forceFill([
            'name' => 'منى خالد',
            'password' => 'Password#12345',
            'status' => AdminStatus::Active,
            'must_change_password' => false,
        ])->save();
        if ($supportRole) {
            $supportAdmin->syncRoles([$supportRole]);
        }

        $invitedAdmin = Admin::firstOrNew(['email' => 'invited@4deal.test']);
        if (! $invitedAdmin->exists) {
            $invitedAdmin->forceFill([
                'name' => 'كريم ناصر',
                'password' => Str::random(40),
                'status' => AdminStatus::Invited,
                'invited_by' => $superAdmin->id,
            ])->save();
            if ($contentRole) {
                $invitedAdmin->syncRoles([$contentRole]);
            }
        }

        $deactivatedAdmin = Admin::firstOrNew(['email' => 'deactivated@4deal.test']);
        $deactivatedAdmin->forceFill([
            'name' => 'حساب موقوف',
            'password' => 'Password#12345',
            'status' => AdminStatus::Deactivated,
            'must_change_password' => false,
        ])->save();
        if ($contentRole) {
            $deactivatedAdmin->syncRoles([$contentRole]);
        }
    }
}
