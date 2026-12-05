<?php

namespace Modules\Admin\Http\Middleware;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:admin. While must_change_password is set, only the routes outside this middleware answer
 * (change password, sign out, refresh, own permissions).
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin instanceof Admin && $admin->must_change_password) {
            throw new ApiException(ErrorCode::PasswordChangeRequired);
        }

        return $next($request);
    }
}
