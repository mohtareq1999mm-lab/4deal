<?php

namespace Modules\Authorization\Actions;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Modules\Admin\Models\Admin;

/**
 * Nobody grants a permission they do not hold (D27).
 */
class EnsureActorHoldsPermissions
{
    /**
     * @param  iterable<string>  $names
     */
    public function handle(Admin $actor, iterable $names): void
    {
        $held = $actor->getAllPermissions()->pluck('name')->all();
        $unheld = array_values(array_diff([...$names], $held));

        if ($unheld !== []) {
            throw new ApiException(ErrorCode::CannotGrantUnheldPermission, ['permissions' => $unheld]);
        }
    }
}
