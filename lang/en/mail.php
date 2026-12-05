<?php

return [
    'verification_code' => [
        'subject' => 'Your verification code',
        'body' => 'Your verification code is valid for :minutes minutes. Do not share it with anyone.',
    ],
    'password_changed' => [
        'subject' => 'Your password was changed',
        'body' => 'Your password was changed and you were signed out of all devices. If this was not you, recover your account right away.',
    ],
    'payment_methods_changed' => [
        'subject' => 'Payment methods changed',
        'body' => 'Payment method details were changed by :name. Review the change in the audit log.',
    ],
];
