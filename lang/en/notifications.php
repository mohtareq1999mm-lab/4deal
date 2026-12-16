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
    'ads_grace_reminder' => ':count of your stopped ads are deleted in :days days. Get a package or move them to another subscription.',
    'ads_deleted_after_grace' => 'The :days days are over: :count of your stopped ads were deleted.',
    'ads_returned' => ':count of your stopped ads are back in :package. Places left for new ads: :left.',
    'ads_choice_open' => 'You have :count stopped ads but :package has :places places. Choose which come back before :ends.',
    'ads_choice_24h' => '1 day left to choose which ads come back in :package (:count ads, :places places). The choice closes :ends.',
    'ads_choice_6h' => '6 hours left to choose which ads come back in :package (:count ads, :places places). The choice closes :ends.',
    'ads_choice_applied' => 'The choice time in :package ended: your :kept oldest ads came back and :removed were deleted.',
];
