<?php

use Modules\Identity\Models\OneTimePassword;

/*
 * spatie/laravel-one-time-passwords settings (see ADR 0009). Expiry, length and attempts are read from
 * config/identity.php 'codes' when a code is issued; the rest is fixed here.
 */
return [
    'default_expires_in_minutes' => 10,
    'only_one_active_one_time_password_per_user' => false,
    'enforce_same_origin' => false,
    'password_length' => 6,
    'model' => OneTimePassword::class,
];
