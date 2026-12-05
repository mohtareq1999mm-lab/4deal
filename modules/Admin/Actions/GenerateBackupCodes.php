<?php

namespace Modules\Admin\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminBackupCode;

/**
 * Replaces all backup codes of an Admin with 8 new ones. Returns them in plain text once.
 */
class GenerateBackupCodes
{
    public const COUNT = 8;

    /**
     * @return list<string>
     */
    public function handle(Admin $admin): array
    {
        $codes = array_map(fn () => strtoupper(Str::random(10)), range(1, self::COUNT));

        DB::transaction(function () use ($admin, $codes): void {
            AdminBackupCode::where('admin_id', $admin->id)->delete();

            foreach ($codes as $code) {
                AdminBackupCode::create(['admin_id' => $admin->id, 'code_hash' => AdminBackupCode::hash($code)]);
            }
        });

        return $codes;
    }
}
