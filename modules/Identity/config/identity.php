<?php

return [
    'codes' => [
        'length' => 6,
        'ttl_minutes' => 10,
        'max_attempts' => 3,
        'resend_seconds' => 60,
        'max_per_hour' => 3,
    ],

    'registration' => [
        'ip_max_per_hour' => 10,
        'pending_hours' => 48,
    ],

    'sign_in' => [
        'max_wrong_passwords' => 5,
        'lock_minutes' => 15,
        'ip_max_wrong_passwords' => 20,
    ],

    'refresh' => [
        'grace_seconds' => 20,
        'status_cache_seconds' => 60,
    ],

    /*
     * Session rules per guard. Sliding sessions are extended on every refresh;
     * fixed sessions end 'days' after sign-in.
     */
    'sessions' => [
        'admin' => ['days' => 1, 'sliding' => false, 'cookie' => 'admin_refresh', 'path' => '/api/v1/admin/auth'],
        'api' => ['days' => 30, 'sliding' => true, 'cookie' => 'refresh', 'path' => '/api/v1/auth'],
    ],
];
