<?php

namespace Modules\Admin\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Mail\AdminInvitationMail;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\Actions\EnsureActorHoldsPermissions;
use Modules\Authorization\Repositories\RoleRepository;
use Modules\Identity\Actions\IssueVerificationCode;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;
use Spatie\Permission\Models\Role;

/**
 * Inviting an Admin and the invited Admin accepting. The invitation id is the encrypted Admin id (D22);
 * it only works while the Admin is still invited, so it is single use.
 */
class AdminInvitationService
{
    public function __construct(
        private AdminRepository $admins,
        private RoleRepository $roles,
        private AdminBackupCodeService $backupCodes,
        private IssueVerificationCode $codes,
        private VerifyVerificationCode $verify,
        private EnsureActorHoldsPermissions $ensureHolds,
        private AuditLogger $audit,
    ) {}

    /**
     * Creates an invited Admin with the chosen roles and emails the code.
     *
     * @param  list<int>  $roleIds
     */
    public function invite(Admin $actor, string $email, string $name, array $roleIds): Admin
    {
        $roles = $this->roles->findManyByIds($roleIds);
        $this->ensureHolds->handle($actor, $roles->flatMap(fn (Role $role) => $this->roles->permissionNames($role)));

        $admin = DB::transaction(function () use ($actor, $email, $name, $roles): Admin {
            $admin = $this->admins->create([
                'name' => $name, 'email' => $email, 'password' => Str::random(40),
                'status' => AdminStatus::Invited, 'invited_by' => $actor->id,
            ]);
            $this->admins->syncRoles($admin, $roles);
            $this->audit->log('admin.invited', $admin, new: ['email' => $email, 'name' => $name, 'roles' => $roles->pluck('name')->all()], actor: $actor);

            return $admin;
        });

        $this->sendCode($admin);

        return $this->admins->withRoles($admin);
    }

    /**
     * Issues and emails a new code for the invitation.
     */
    public function resendCode(string $invitation): void
    {
        $this->sendCode($this->resolve($invitation));
    }

    /**
     * Checks the code, sets the password and returns the 8 backup codes once.
     *
     * @return list<string>
     */
    public function accept(string $invitation, string $code, string $password): array
    {
        $admin = $this->resolve($invitation);
        $this->verify->handle($admin->email, VerificationPurpose::AdminInvitation, $code);

        return DB::transaction(function () use ($admin, $password): array {
            $this->admins->update($admin, ['password' => $password, 'status' => AdminStatus::Active, 'must_change_password' => false]);
            $this->audit->log('admin.invitation_accepted', $admin, actor: $admin);

            return $this->backupCodes->generate($admin);
        });
    }

    private function sendCode(Admin $admin): void
    {
        $code = $this->codes->handle($admin->email, VerificationPurpose::AdminInvitation);

        Mail::to($admin->email)->send(new AdminInvitationMail(Crypt::encryptString((string) $admin->id), $code));
    }

    private function resolve(string $invitation): Admin
    {
        try {
            $admin = $this->admins->find((int) Crypt::decryptString($invitation));
        } catch (DecryptException) {
            $admin = null;
        }

        if (! $admin || $admin->status !== AdminStatus::Invited) {
            throw new ApiException(ErrorCode::ChallengeInvalid);
        }

        return $admin;
    }
}
