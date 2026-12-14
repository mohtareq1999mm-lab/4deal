<?php

return [
    'verification_code' => [
        'subject' => 'Your verification code',
        'body' => 'Your verification code is valid for :minutes minutes. Do not share it with anyone.',
    ],
    'account_notice' => [
        'email_changed' => [
            'subject' => 'Your email was changed',
            'body' => 'The email of your account was changed to another address. If this was not you, contact support now.',
        ],
        'mobile_released' => [
            'subject' => 'Your mobile number was released',
            'body' => 'The mobile number on your account was removed by our team so its owner can use it. Add a mobile number in your account details to keep posting ads.',
        ],
    ],
    'password_changed' => [
        'subject' => 'Your password was changed',
        'body' => 'Your password was changed and you were signed out of all devices. If this was not you, recover your account right away.',
    ],
    'payment_methods_changed' => [
        'subject' => 'Payment methods changed',
        'body' => 'Payment method details were changed by :name. Review the change in the audit log.',
    ],
    'ad_approved' => [
        'subject' => 'Your ad was approved',
        'body' => 'Your ad ":title" was approved and is now live.',
    ],
    'ad_rejected' => [
        'subject' => 'Your ad was rejected',
        'body' => 'Your ad ":title" was rejected. Reason:',
    ],
];
