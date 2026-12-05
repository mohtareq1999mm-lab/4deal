<?php

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminBackupCode;
use Modules\Admin\Repositories\AdminBackupCodeRepository;

/**
 * Replaces all backup codes of an Admin with 8 new ones. Returns them in plain text once.
 */
class AdminBackupCodeService
{
    public const COUNT = 8;

    public function __construct(private AdminBackupCodeRepository $backupCodes) {}

    /**
     * @return list<string>
     */
    public function generate(Admin $admin): array
    {
        $codes = array_map(fn () => strtoupper(Str::random(10)), range(1, self::COUNT));

        DB::transaction(fn () => $this->backupCodes->replaceFor($admin->id, array_map(AdminBackupCode::hash(...), $codes)));

        return $codes;
    }

    /**
     * One-time use: only a code that is still unused matches.
     */
    public function consume(Admin $admin, string $code): bool
    {
        return $this->backupCodes->consume($admin->id, AdminBackupCode::hash($code));
    }
}
