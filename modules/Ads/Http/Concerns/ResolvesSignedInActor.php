<?php

namespace Modules\Ads\Http\Concerns;

use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;

/**
 * The signed-in Admin or user of a request behind the `auth:admin` or `auth:api` middleware.
 */
trait ResolvesSignedInActor
{
    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
