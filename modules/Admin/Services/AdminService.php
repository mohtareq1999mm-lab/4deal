<?php

namespace Modules\Admin\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\Repositories\RoleRepository;
use Modules\Authorization\Services\RoleService;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Repositories\RefreshTokenRepository;

/**
 * Admin accounts: the list, deactivation, the Admin's own password and backup codes, and the first Super Admin.
 */
class AdminService
{
    public function __construct(
        private AdminRepository $admins,
        private RoleRepository $roles,
        private AdminBackupCodeService $backupCodes,
        private AuditLogger $audit,
        private RevokeTokens $revoke,
        private RefreshTokenRepository $refreshTokens,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Admin>
     */
    public function list(int $perPage): LengthAwarePaginator
    {
        return $this->admins->paginateWithRoles($perPage);
    }

    /**
     * Deactivates an Admin and signs them out everywhere at once (tokens revoked, status cache cleared).
     * The last active Super Admin cannot be deactivated.
     */
    public function deactivate(Admin $actor, Admin $target): Admin
    {
        DB::transaction(function () use ($actor, $target): void {
            $activeSuperAdmins = $this->admins->lockActiveIdsWithRole(RoleService::SUPER_ADMIN);

            if ($activeSuperAdmins->contains($target->id) && $activeSuperAdmins->count() <= 1) {
                throw new ApiException(ErrorCode::LastSuperAdmin);
            }

            $old = $target->status->value;
            $this->admins->update($target, ['status' => AdminStatus::Deactivated]);
            $this->revoke->forAccount($target);
            $this->audit->log('admin.deactivated', $target, ['status' => $old], ['status' => AdminStatus::Deactivated->value], actor: $actor);
        });

        return $this->admins->withRoles($target);
    }

    /**
     * Sets a new password, signs out the Admin's other sessions ($currentRefreshToken keeps this one) and emails a notice.
     * On the forced first change it also creates the backup codes.
     *
     * @return list<string> backup codes, empty when this was not the forced first change
     */
    public function changePassword(Admin $admin, string $password, ?string $currentRefreshToken): array
    {
        $codes = DB::transaction(function () use ($admin, $password, $currentRefreshToken): array {
            $first = $admin->must_change_password;
            $this->admins->update($admin, ['password' => $password, 'must_change_password' => false]);
            $this->refreshTokens->revokeOtherSessions($admin, $currentRefreshToken);
            $this->audit->log('admin.password_changed', $admin, actor: $admin);

            return $first ? $this->backupCodes->generate($admin) : [];
        });

        Mail::to($admin->email)->send(new PasswordChangedMail);

        return $codes;
    }

    /**
     * @return list<string>
     */
    public function regenerateBackupCodes(Admin $admin): array
    {
        $codes = $this->backupCodes->generate($admin);
        $this->audit->log('admin.backup_codes_regenerated', $admin, actor: $admin);

        return $codes;
    }

    public function exists(): bool
    {
        return $this->admins->exists();
    }

    /**
     * Creates a Super Admin who must change the password at first sign-in.
     *
     * @param  array<string, mixed>  $attributes  name, email, password
     */
    public function createFirstSuperAdmin(array $attributes): Admin
    {
        $admin = $this->admins->create($attributes + ['must_change_password' => true]);
        $this->admins->assignRole($admin, $this->roles->findOrCreate(RoleService::SUPER_ADMIN));

        return $admin;
    }
}
