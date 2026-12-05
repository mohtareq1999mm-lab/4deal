<?php

return [
    'validation' => [
        'failed' => 'The given data is invalid.',
        'arabic_required' => 'The Arabic text is required.',
    ],
    'auth' => [
        'unauthenticated' => 'You must sign in first.',
        'forbidden' => 'You are not allowed to do this.',
        'invalid_credentials' => 'The credentials are incorrect.',
        'account_suspended' => 'Your account is suspended. Contact support.',
        'account_deactivated' => 'This account is deactivated.',
        'too_many_attempts' => 'Too many attempts. Try again later.',
        'code_invalid' => 'The code is incorrect.',
        'code_expired' => 'The code has expired.',
        'code_burned' => 'The code is no longer valid. Request a new one.',
        'challenge_invalid' => 'The sign-in step is invalid. Start again.',
        'token_expired' => 'The session has expired. Sign in again.',
        'refresh_reused' => 'This session was revoked. Sign in again.',
        'captcha_failed' => 'The CAPTCHA check failed.',
        'wrong_guard' => 'This token cannot be used here.',
    ],
    'http' => [
        'not_found' => 'The resource was not found.',
        'method_not_allowed' => 'The method is not allowed.',
        'too_many_requests' => 'Too many attempts. Try again later.',
    ],
    'settings' => [
        'unknown_key' => 'This setting does not exist.',
        'out_of_limits' => 'The value is outside the allowed limits.',
        'invalid_image' => 'The image must be a PNG or JPG file within the size limit.',
    ],
    'legal' => [
        'version_locked' => 'A published version cannot be edited.',
        'no_draft' => 'There is no draft to publish.',
    ],
    'authz' => [
        'cannot_edit_own_roles' => 'You cannot edit your own roles.',
        'cannot_grant_unheld_permission' => 'You cannot grant a permission you do not hold.',
        'last_super_admin' => 'The last Super Admin cannot be removed or demoted.',
        'role_locked' => 'This role is protected and cannot be changed or deleted.',
    ],
    'server' => [
        'error' => 'An unexpected error occurred.',
    ],
];
