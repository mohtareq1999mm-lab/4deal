<?php

namespace Modules\Authorization\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Admin\Models\Admin;
use Modules\Admin\Repositories\AdminRepository;

/**
 * Nobody grants a permission they do not hold (D27).
 */
class EnsureActorHoldsPermissions
{
    public function __construct(private AdminRepository $admins) {}

    /**
     * @param  iterable<int, string>  $names
     */
    public function handle(Admin $actor, iterable $names): void
    {
        $held = $this->admins->permissionNames($actor);
        $unheld = array_values(array_diff([...$names], $held));

        if ($unheld !== []) {
            throw new ApiException(ErrorCode::CannotGrantUnheldPermission, ['permissions' => $unheld]);
        }
    }
}
