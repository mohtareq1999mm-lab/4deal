<?php

/*
 * Secrets only. Other JWT settings live in modules/Identity/config/jwt.php.
 */
return [
    'secret' => env('JWT_SECRET'),
    'algo' => env('JWT_ALGO', 'HS256'),
];
