<?php

namespace Modules\Admin\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\RevokeTokens;

/**
 * Deactivates an Admin and signs them out everywhere at once (tokens revoked, status cache cleared).
 */
class DeactivateAdmin
{
    public const SUPER_ADMIN = 'super-admin';

    public function __construct(private AuditLogger $audit, private RevokeTokens $revoke) {}

    public function handle(Admin $actor, Admin $target): Admin
    {
        return DB::transaction(function () use ($actor, $target): Admin {
            $activeSuperAdmins = Admin::role(self::SUPER_ADMIN)->where('status', AdminStatus::Active)->lockForUpdate()->pluck('admins.id');

            if ($activeSuperAdmins->contains($target->id) && $activeSuperAdmins->count() <= 1) {
                throw new ApiException(ErrorCode::LastSuperAdmin);
            }

            $old = $target->status->value;
            $target->update(['status' => AdminStatus::Deactivated]);
            $this->revoke->forAccount($target);
            $this->audit->log('admin.deactivated', $target, ['status' => $old], ['status' => AdminStatus::Deactivated->value], actor: $actor);

            return $target;
        });
    }
}
