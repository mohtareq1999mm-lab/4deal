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
        'current_password_wrong' => 'The current password is incorrect.',
        'google_only_account' => 'Your account uses Google. Sign in with Google, or use Forgot password to create a password.',
        'google_disabled' => 'Sign in with Google is not available right now.',
        'google_token_invalid' => 'The Google sign-in could not be verified. Try again.',
        'google_email_unverified' => 'Your Google email is not verified.',
        'account_suspended' => 'Your account is suspended. Contact support.',
        'account_deactivated' => 'This account is deactivated.',
        'password_change_required' => 'You must change your password before continuing.',
        'too_many_attempts' => 'Too many attempts. Try again later.',
        'code_invalid' => 'The code is incorrect.',
        'code_expired' => 'The code has expired.',
        'code_burned' => 'The code is no longer valid. Request a new one.',
        'backup_code_invalid' => 'The backup code is wrong or already used.',
        'challenge_invalid' => 'The sign-in step is invalid. Start again.',
        'token_expired' => 'The session has expired. Sign in again.',
        'refresh_reused' => 'This session was revoked. Sign in again.',
        'captcha_failed' => 'The CAPTCHA check failed.',
        'wrong_guard' => 'This token cannot be used here.',
        'registrations_disabled' => 'New registrations are closed right now.',
    ],
    'identity' => [
        'email_taken' => 'This email is already registered.',
        'mobile_taken' => 'This mobile number is already registered. Contact support if it is yours.',
        'common_password' => 'This password is too common or equals your mobile number.',
        'arabic_digits_not_allowed' => 'Use English digits (0-9) for the mobile number.',
        'user_state_invalid' => 'This action cannot be done on an account in its current status.',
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
    'locations' => [
        'invalid_parent' => 'The parent of an area must be a governorate.',
        'in_use' => 'This location cannot be removed because it is in use or has areas.',
        'must_be_area' => 'The area must be a visible area, not a governorate.',
    ],
    'catalog' => [
        'max_depth_exceeded' => 'The category tree cannot go deeper than the allowed number of levels.',
        'category_has_ads' => 'This category holds ads, so it cannot get subcategories or be removed. Move its ads first.',
        'category_has_children' => 'This category has subcategories, so it cannot be removed. Remove or move them first.',
        'invalid_parent' => 'A category cannot be moved under itself or under one of its own subcategories.',
        'field_not_filterable' => 'This field type cannot be used for filtering. Only number, choice and yes-or-no fields can be filterable.',
        'label_taken' => 'A visible field with the same Arabic label already exists in this category, in a category above it or in one below it. Change the label first.',
        'system_field' => 'This is a system field and cannot be hidden.',
        'category_not_postable' => 'Ads cannot be posted in this category. Choose a visible subcategory with no subcategories of its own.',
    ],
    'ads' => [
        'invalid_state' => 'This action is not allowed for the ad in its current state.',
    ],
    'media' => [
        'invalid_upload' => 'One of the uploaded files is missing, already used, too large or not an allowed format. Upload it again.',
    ],
    'server' => [
        'error' => 'An unexpected error occurred.',
    ],
];
