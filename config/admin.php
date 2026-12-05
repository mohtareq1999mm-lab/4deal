<?php

/*
 | Env-bound values for the Admin module. Everything else lives in modules/Admin/config.
 */
return [
    'first_super_admin' => [
        'name' => env('FIRST_ADMIN_NAME', 'Super Admin'),
        'email' => env('FIRST_ADMIN_EMAIL'),
        'password' => env('FIRST_ADMIN_PASSWORD'),
    ],
];
