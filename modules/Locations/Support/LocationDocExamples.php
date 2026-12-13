<?php

namespace Modules\Locations\Support;

/**
 * Example response bodies for the API reference (Scramble `#[Response(examples: ...)]`). Shapes copy what
 * LocationResource, the Locations tree and AccountResource return.
 */
final class LocationDocExamples
{
    public const REQUEST_ID = '4e8a1d30-5b7c-4f29-a6d1-93c0e2b7f154';

    /** Response types (PHPDoc array shapes) for the endpoints whose `data` Scramble cannot infer from a Resource. */
    public const LOCATION_TREE_TYPE = 'array{success: true, data: list<array{id: int, name: array{ar: string|null, en: string|null}, position: int, is_hidden: bool, areas: list<array{id: int, name: array{ar: string|null, en: string|null}, position: int, is_hidden: bool}>}>, request_id: string}';

    public const PUBLIC_LOCATION_TREE_TYPE = 'array{success: true, data: list<array{id: int, name: string, areas: list<array{id: int, name: string}>}>, request_id: string}';

    public const LOCATION = [
        'id' => 28,
        'parent_id' => 5,
        'name' => ['ar' => 'مدينة نصر', 'en' => 'Nasr City'],
        'position' => 3,
        'is_hidden' => false,
    ];

    public const LOCATION_HIDDEN = [
        'id' => 28,
        'parent_id' => 5,
        'name' => ['ar' => 'مدينة نصر', 'en' => 'Nasr City'],
        'position' => 3,
        'is_hidden' => true,
    ];

    public const LOCATION_TREE = [
        [
            'id' => 5,
            'name' => ['ar' => 'القاهرة', 'en' => 'Cairo'],
            'position' => 1,
            'is_hidden' => false,
            'areas' => [
                ['id' => 28, 'name' => ['ar' => 'مدينة نصر', 'en' => 'Nasr City'], 'position' => 3, 'is_hidden' => false],
                ['id' => 29, 'name' => ['ar' => 'المعادي', 'en' => null], 'position' => 4, 'is_hidden' => true],
            ],
        ],
    ];

    public const PUBLIC_LOCATION_TREE = [
        [
            'id' => 5,
            'name' => 'القاهرة',
            'areas' => [
                ['id' => 28, 'name' => 'مدينة نصر'],
            ],
        ],
    ];

    public const ACCOUNT = [
        'id' => 104,
        'email' => 'mona@example.com',
        'mobile' => '+201001234567',
        'mobile_missing' => false,
        'locale' => 'ar',
        'area' => ['id' => 28, 'name' => 'مدينة نصر', 'governorate' => ['id' => 5, 'name' => 'القاهرة']],
    ];

    public const LOCATION_OK = ['success' => true, 'data' => self::LOCATION, 'request_id' => self::REQUEST_ID];

    public const LOCATION_HIDDEN_OK = ['success' => true, 'data' => self::LOCATION_HIDDEN, 'request_id' => self::REQUEST_ID];

    public const LOCATION_TREE_OK = ['success' => true, 'data' => self::LOCATION_TREE, 'request_id' => self::REQUEST_ID];

    public const PUBLIC_LOCATION_TREE_OK = ['success' => true, 'data' => self::PUBLIC_LOCATION_TREE, 'request_id' => self::REQUEST_ID];

    public const ACCOUNT_OK = ['success' => true, 'data' => self::ACCOUNT, 'request_id' => self::REQUEST_ID];

    public const LOCATIONS_REORDERED = ['success' => true, 'data' => null, 'message' => 'تمت إعادة ترتيب المواقع.', 'request_id' => self::REQUEST_ID];

    public const LOCATION_REMOVED = ['success' => true, 'data' => null, 'message' => 'تم حذف الموقع.', 'request_id' => self::REQUEST_ID];
}
