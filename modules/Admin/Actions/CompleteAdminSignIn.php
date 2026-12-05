<?php

namespace Modules\Admin\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminBackupCode;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Actions\VerifyVerificationCode;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Models\VerificationCode;
use Modules\Identity\Support\TokenPair;

/**
 * Admin sign-in step 2: challenge id plus the emailed code. Only here are tokens issued.
 */
class CompleteAdminSignIn
{
    public function __construct(
        private VerifyVerificationCode $verify,
        private IssueTokens $tokens,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{0: Admin, 1: TokenPair}
     */
    public function handle(string $challengeId, ?string $code, ?string $backupCode = null): array
    {
        $challenge = VerificationCode::where('challenge_id', $challengeId)
            ->where('purpose', VerificationPurpose::AdminSignIn)->first();
        $admin = $challenge ? Admin::where('email', $challenge->email)->first() : null;

        if (! $admin || $challenge->cancelled_at || $challenge->consumed_at) {
            throw new ApiException(ErrorCode::ChallengeInvalid);
        }

        try {
            if ($backupCode !== null && $backupCode !== '') {
                $this->useBackupCode($admin, $challenge, $backupCode);
            } else {
                $this->verify->handle($admin->email, VerificationPurpose::AdminSignIn, (string) $code, $challengeId);
            }
        } catch (ApiException $e) {
            $this->audit->log('admin.sign_in_failed', $admin, reason: $e->errorCode->value, actor: $admin);

            throw $e;
        }

        if (! $admin->isActive()) {
            throw new ApiException(ErrorCode::AccountDeactivated);
        }

        $pair = $this->tokens->handle('admin', $admin);
        $this->audit->log('admin.sign_in', $admin, actor: $admin);

        return [$admin, $pair];
    }

    /**
     * One-time use: the update only matches a code that is still unused.
     */
    private function useBackupCode(Admin $admin, VerificationCode $challenge, string $backupCode): void
    {
        $used = AdminBackupCode::where('admin_id', $admin->id)
            ->where('code_hash', AdminBackupCode::hash($backupCode))
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        if ($used !== 1) {
            throw new ApiException(ErrorCode::BackupCodeInvalid);
        }

        $challenge->update(['consumed_at' => now()]);
        $this->audit->log('admin.backup_code_used', $admin, actor: $admin);
    }
}
