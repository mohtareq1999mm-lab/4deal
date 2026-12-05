<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\UserRepository;
use Modules\Identity\Support\AccountState;

/**
 * Admin-side user management: list, details, suspend and reactivate. Both status changes are audited with the reason.
 */
class UserAdministrationService
{
    public function __construct(private UserRepository $users, private AuditLogger $audit, private RevokeTokens $revoke) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function list(?string $search, ?UserStatus $status, int $perPage): LengthAwarePaginator
    {
        return $this->users->paginate($search, $status, $perPage);
    }

    public function details(int $id): User
    {
        return $this->users->find($id);
    }

    /**
     * Signs the user out everywhere: refresh tokens revoked, tokens_valid_after set, status cache cleared.
     */
    public function suspend(Admin $actor, int $id, string $reason): User
    {
        return DB::transaction(function () use ($actor, $id, $reason): User {
            $user = $this->users->findForUpdate($id);

            if ($user->status !== UserStatus::Active) {
                throw new ApiException(ErrorCode::UserStateInvalid);
            }

            $this->users->setStatus($user, UserStatus::Suspended);
            $this->revoke->forAccount($user);
            $this->audit->log('user.suspended', $user, ['status' => UserStatus::Active->value], ['status' => UserStatus::Suspended->value], $reason, $actor);

            return $user;
        });
    }

    public function reactivate(Admin $actor, int $id): User
    {
        return DB::transaction(function () use ($actor, $id): User {
            $user = $this->users->findForUpdate($id);

            if ($user->status !== UserStatus::Suspended) {
                throw new ApiException(ErrorCode::UserStateInvalid);
            }

            $this->users->setStatus($user, UserStatus::Active);
            AccountState::forget($user);
            $this->audit->log('user.reactivated', $user, ['status' => UserStatus::Suspended->value], ['status' => UserStatus::Active->value], actor: $actor);

            return $user;
        });
    }
}
