<?php

return [
    'ad_approved' => 'Your ad ":title" was approved.',
    'ad_rejected' => 'Your ad ":title" was rejected. Reason: :reason',
    'paid_ad_rejected' => 'Your ad ":title" was rejected: :reason. Its place is back in :package (:left places left). The place is not reserved: a new ad can take it. If the package is full or has ended, you can resubmit this ad as a free ad.',
    'revision_approved' => [
        'edit' => 'The edit of your ad ":title" was approved. The ad is live with the new details.',
        'replace' => 'The replacement for your ad ":title" was approved and is now live.',
        'correction' => 'The correction of your ad ":title" was approved and the ad is live again.',
    ],
    'revision_rejected' => [
        'edit' => 'The edit of your ad ":title" was rejected. The ad stays as it was. Reason: :reason',
        'replace' => 'The replacement for your ad ":title" was rejected. The ad stays as it was. Reason: :reason',
        'correction' => 'The correction of your ad ":title" was rejected. Reason: :reason',
    ],
    'ad_suspended' => 'Your ad ":title" was suspended. Reason: :reason. :mode',
    'ad_reinstated' => 'The suspension of your ad ":title" was lifted.',
    'ad_moved' => 'Your ad ":title" was moved to the category ":category".',
    'ad_move_summary' => ':count of your ads were moved to the category ":category".',
    'ad_expired' => 'Your ad ":title" expired.',
    'subscription_gift_received' => 'Gift from 4Deal: :package. Starts :starts, ends :ends.',
    'subscription_started' => 'Your subscription to :package started. It ends :ends.',
    'subscription_ending' => 'Your subscription to :package ends in :days days (:ends).',
    'subscription_ended' => 'Your subscription to :package ended and its live ads were stopped.',
];
