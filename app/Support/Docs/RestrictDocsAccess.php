<?php

namespace App\Support\Docs;

use App\Support\Api\ApiResponse;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Authorization\Enums\Permission;
use Symfony\Component\HttpFoundation\Response;

/**
 * Docs are open outside production. In production only an Admin (bearer token, admin guard) who holds `docs.view` gets in.
 */
class RestrictDocsAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction()) {
            return $next($request);
        }

        $admin = Auth::guard('admin')->user();

        if ($admin === null) {
            return ApiResponse::error(ErrorCode::Unauthenticated);
        }

        if (! $admin->hasPermissionTo(Permission::DocsView->value, 'admin')) {
            return ApiResponse::error(ErrorCode::Forbidden);
        }

        return $next($request);
    }
}
