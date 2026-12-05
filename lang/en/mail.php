<?php

return [
    'verification_code' => [
        'subject' => 'Your verification code',
        'body' => 'Your verification code is valid for :minutes minutes. Do not share it with anyone.',
    ],
    'account_notice' => [
        'password_changed' => [
            'subject' => 'Your password was changed',
            'body' => 'The password of your account was changed and your other sessions were signed out. If this was not you, reset your password now and contact support.',
        ],
        'email_changed' => [
            'subject' => 'Your email was changed',
            'body' => 'The email of your account was changed to another address. If this was not you, contact support now.',
        ],
    ],
    'payment_methods_changed' => [
        'subject' => 'Payment methods changed',
        'body' => 'Payment method details were changed by :name. Review the change in the audit log.',
    ],
];
