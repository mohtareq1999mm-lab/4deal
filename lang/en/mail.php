<?php

return [
    'ad_moved' => [
        'subject' => 'Your ad was moved to another category',
        'body' => 'Your ad ":title" was moved to the category ":category". Open it to fill in the fields of the new category the next time you edit it.',
    ],
    'ad_move_summary' => [
        'subject' => 'Your ads were moved to another category',
        'body' => ':count of your ads were moved to the category ":category". Open them to fill in the fields of the new category the next time you edit them.',
    ],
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
        'paid_note' => 'Its place is back in :package (:left places left). The place is not reserved: a new ad can take it. If the package is full or has ended, you can resubmit this ad as a free ad.',
    ],
    'revision_approved' => [
        'subject' => 'The change to your ad was approved',
        'body' => [
            'edit' => 'The edit of your ad ":title" was approved. The ad is live with the new details.',
            'replace' => 'The replacement for your ad ":title" was approved and is now live.',
            'correction' => 'The correction of your ad ":title" was approved and the ad is live again.',
        ],
    ],
    'revision_rejected' => [
        'subject' => 'The change to your ad was rejected',
        'body' => [
            'edit' => 'The edit of your ad ":title" was rejected. The ad stays as it was. Reason:',
            'replace' => 'The replacement for your ad ":title" was rejected. The ad stays as it was. Reason:',
            'correction' => 'The correction of your ad ":title" was rejected. Reason:',
        ],
        'suspension_final' => 'This was your third rejected correction: the suspension is now final.',
    ],
    'ad_suspended' => [
        'subject' => 'Your ad was suspended',
        'body' => 'Your ad ":title" was suspended. Reason:',
        'mode_correction' => 'You can correct the ad and send it for review again (up to 3 times).',
        'mode_final' => 'This suspension is final.',
    ],
    'ad_expired' => [
        'subject' => 'Your ad expired',
        'body' => 'Your ad ":title" expired and is no longer live.',
    ],
    'ad_reinstated' => [
        'subject' => 'Your ad was reinstated',
        'body' => 'The suspension of your ad ":title" was lifted.',
    ],
    'review_rejected' => [
        'subject' => 'Your review was rejected',
        'body' => 'Your review of the ad ":title" was rejected. You can edit it and it will be reviewed again. Reason:',
    ],
    'payment_rejected' => [
        'subject' => 'Your payment request was rejected',
        'body' => 'Your payment request for :package was rejected. Reason: :reason. You can send a new request at any time.',
    ],
    'payment_confirmed' => [
        'subject' => 'Your payment was confirmed',
        'body' => 'Your payment for :package was confirmed (:total EGP). Your invoice :number is attached.',
    ],
    'subscription_gift_received' => [
        'subject' => 'You received a gift from 4Deal',
        'body' => '4Deal gave you the package :package. It starts :starts and ends :ends.',
    ],
    'subscription_started' => [
        'subject' => 'Your subscription started',
        'body' => 'Your subscription to :package started. It ends :ends.',
    ],
    'subscription_ending' => [
        'subject' => 'Your subscription is ending soon',
        'body' => 'Your subscription to :package ends in :days days (:ends). Your ads stop when it ends.',
    ],
    'subscription_ended' => [
        'subject' => 'Your subscription ended',
        'body' => 'Your subscription to :package ended and your live ads were stopped.',
    ],
    'ads_grace_reminder' => [
        'subject' => 'Your stopped ads are deleted in :days days',
        'body' => ':count of your stopped ads are deleted in :days days. Get a package or move them to another subscription.',
    ],
    'ads_deleted_after_grace' => [
        'subject' => 'Your stopped ads were deleted',
        'body' => 'The :days days are over: :count of your stopped ads were deleted.',
    ],
    'ads_returned' => [
        'subject' => 'Your ads are back',
        'body' => ':count of your stopped ads are back in :package. Places left for new ads: :left.',
    ],
    'ads_choice_open' => [
        'subject' => 'Choose which ads come back',
        'body' => 'You have :count stopped ads but :package has :places places. Choose which come back before :ends, or we keep the oldest.',
    ],
    'ads_choice_24h' => [
        'subject' => '1 day left to choose your ads',
        'body' => '1 day left to choose which ads come back in :package (:count ads, :places places). The choice closes :ends.',
    ],
    'ads_choice_6h' => [
        'subject' => '6 hours left to choose your ads',
        'body' => '6 hours left to choose which ads come back in :package (:count ads, :places places). The choice closes :ends.',
    ],
    'ads_choice_applied' => [
        'subject' => 'Your choice was applied automatically',
        'body' => 'The choice time in :package ended: your :kept oldest ads came back and :removed were deleted.',
    ],
];
