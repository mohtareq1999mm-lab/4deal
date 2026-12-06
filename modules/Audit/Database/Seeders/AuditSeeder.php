<?php

namespace Modules\Audit\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

class AuditSeeder extends Seeder
{
    public function run(AuditLogger $audit): void
    {
        if (AuditEntry::query()->exists()) {
            return;
        }

        $admin = Admin::where('email', 'super@4deal.test')->first();
        $suspended = User::where('email', 'suspended@4deal.test')->first();

        if ($admin) {
            $audit->log('admin.sign_in', $admin, actor: $admin);
        }

        if ($suspended && $admin) {
            $audit->log(
                'user.suspended',
                $suspended,
                ['status' => UserStatus::Active->value],
                ['status' => UserStatus::Suspended->value],
                'مخالفة شروط الاستخدام',
                $admin,
            );
        }
    }
}
