<?php

namespace Modules\Subscriptions\Support;

/**
 * Example response bodies for the API reference (Scramble `#[Response(examples: ...)]`). Shapes copy PackageResource
 * and PublicPackageResource.
 */
final class SubscriptionDocExamples
{
    public const REQUEST_ID = '7c1d9e42-3a5b-4e68-b0f7-52a8d6c14e93';

    private const RIGHTS = [
        'home_page_slots' => 3,
        'top_of_category' => true,
        'related_ads' => false,
        'unlocked_category_ids' => [12],
        'max_images_per_ad' => 8,
        'max_videos_per_ad' => 1,
        'ad_limits' => [['ad_number' => 1, 'max_images_per_ad' => 10, 'max_videos_per_ad' => 2]],
    ];

    public const PACKAGE = [
        'id' => 4,
        'name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold'],
        'price' => 500,
        'ads_count' => 20,
        'period_days' => 30,
        'is_on_sale' => true,
    ] + self::RIGHTS;

    public const PACKAGE_STOPPED = ['is_on_sale' => false] + self::PACKAGE;

    public const PACKAGE_LIST = [self::PACKAGE];

    public const PUBLIC_PACKAGE_LIST = [
        ['id' => 4, 'name' => 'باقة ذهبية', 'price' => 500, 'ads_count' => 20, 'period_days' => 30] + self::RIGHTS,
    ];

    public const PACKAGE_OK = ['success' => true, 'data' => self::PACKAGE, 'request_id' => self::REQUEST_ID];

    public const PACKAGE_STOPPED_OK = ['success' => true, 'data' => self::PACKAGE_STOPPED, 'request_id' => self::REQUEST_ID];

    public const PACKAGE_LIST_OK = ['success' => true, 'data' => self::PACKAGE_LIST, 'request_id' => self::REQUEST_ID];

    public const PUBLIC_PACKAGE_LIST_OK = ['success' => true, 'data' => self::PUBLIC_PACKAGE_LIST, 'request_id' => self::REQUEST_ID];

    private const CARD = [
        'id' => 9,
        'source' => 'admin_gift',
        'state' => 'approved',
        'package_id' => 4,
        'package_name' => 'Gold',
        'starts_at' => '2026-12-19T22:00:00+00:00',
        'ends_at' => '2027-01-18T21:59:59+00:00',
        'ads_count' => 20,
        'ads_used' => 0,
        'ads_left' => 20,
        'home_page_slots' => 3,
        'home_page_used' => 0,
        'home_page_left' => 3,
        'card_text' => 'Gift from 4Deal: Gold. Starts 2026-12-20, ends 2027-01-18.',
        'choice_ends_at' => null,
    ];

    public const DASHBOARD_OK = ['success' => true, 'data' => ['free_allowance' => ['slots' => 3, 'used' => 1, 'free' => 2, 'renews_monthly' => true, 'duration_days' => 30], 'subscriptions' => [self::CARD]], 'request_id' => self::REQUEST_ID];

    public const LIST_OK = ['success' => true, 'data' => [self::CARD], 'request_id' => self::REQUEST_ID];

    public const GIFT_OK = ['success' => true, 'data' => self::CARD, 'request_id' => self::REQUEST_ID];

    public const GIFT_PREVIEW_OK = ['success' => true, 'data' => [
        'user' => ['id' => 7, 'name' => 'Sara Ahmed', 'email' => 'sara@example.com'],
        'package' => ['id' => 4, 'name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold'], 'ads_count' => 20, 'period_days' => 30],
        'start_date' => '2026-12-20',
        'end_date' => '2027-01-18',
    ], 'request_id' => self::REQUEST_ID];
}
