<?php

namespace Modules\Admin\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Admin\Enums\AdminStatus;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;

/**
 * Checks the code, sets the password and returns the 8 backup codes once.
 */
class AcceptInvitation
{
    public function __construct(
        private SendInvitationCode $invitations,
        private VerifyVerificationCode $verify,
        private GenerateBackupCodes $backupCodes,
        private AuditLogger $audit,
    ) {}

    /**
     * @return list<string>
     */
    public function handle(string $invitation, string $code, string $password): array
    {
        $admin = $this->invitations->resolve($invitation);
        $this->verify->handle($admin->email, VerificationPurpose::AdminInvitation, $code);

        return DB::transaction(function () use ($admin, $password): array {
            $admin->update(['password' => $password, 'status' => AdminStatus::Active, 'must_change_password' => false]);
            $this->audit->log('admin.invitation_accepted', $admin, actor: $admin);

            return $this->backupCodes->handle($admin);
        });
    }
}
