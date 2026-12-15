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
}
