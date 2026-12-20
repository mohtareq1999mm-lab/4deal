<?php

namespace Modules\Catalog\Support;

/**
 * Example response bodies for the API reference (Scramble `#[Response(examples: ...)]`). Shapes copy what
 * CategoryResource, CategoryFieldResource, CategoryFieldOptionResource, FieldTypeResource and the Catalog services return.
 */
final class CatalogDocExamples
{
    public const REQUEST_ID = '9f1c2b7e-3d4a-4c6b-8e1f-0a2b3c4d5e6f';

    public const IMAGE_URL = 'https://4deal.test/storage/categories/0b6c9a52-7d1e-4f3a-9c8b-2a5d6e7f8091.webp';

    private const TEXTS = 'array{ar: string|null, en: string|null}';

    /** Response types (PHPDoc array shapes) for the endpoints whose `data` Scramble cannot infer from a Resource. */
    public const CATEGORY_TREE_TYPE = 'array{success: true, data: list<array{id: int, parent_id: int|null, name: '.self::TEXTS.', image_url: string, position: int, is_hidden: bool, is_hidden_by_parent: bool, is_restricted: bool, is_restricted_by_parent: bool, can_hold_ads: bool, depth: int, children: list<array<string, mixed>>}>, request_id: string}';

    public const PUBLIC_CATEGORY_TREE_TYPE = 'array{success: true, data: list<array{id: int, parent_id: int|null, name: string, path: string, seo: array{title: string, description: string}, image_url: string, position: int, is_restricted: bool, can_hold_ads: bool, depth: int, children: list<array<string, mixed>>}>, request_id: string}';

    public const PUBLIC_CATEGORY_TYPE = 'array{success: true, data: array{id: int, parent_id: int|null, name: string, path: string, seo: array{title: string, description: string}, image_url: string, position: int, is_restricted: bool, can_hold_ads: bool, depth: int, children: list<array<string, mixed>>}, request_id: string}';

    public const ADMIN_FIELDS_TYPE = 'array{success: true, data: list<array{id: int, category_id: int, field_type: string, label: '.self::TEXTS.', placeholder: '.self::TEXTS.', is_required: bool, is_filterable: bool, is_system: bool, is_active: bool, is_hidden: bool, position: int, settings: array<string, mixed>, inherited_from: array{id: int, name: '.self::TEXTS.'}|null, options: list<array{id: int, name: '.self::TEXTS.', position: int, is_hidden: bool}>}>, request_id: string}';

    public const FIELD_TYPES_TYPE = 'array{success: true, data: list<array{key: string, name: string, settings: list<string>, can_be_filterable: bool, has_options: bool}>, request_id: string}';

    public const FORM_TYPE = 'array{success: true, data: array{category: array{id: int, name: string, can_hold_ads: bool}, fields: list<array{id: int, field_type: string, label: string, placeholder: string|null, is_required: bool, is_filterable: bool, inherited: bool, options?: list<array{id: int, name: string}>, limits?: array<string, mixed>, settings?: array<string, mixed>}>, gallery: array{field_id: int, label: string, is_required: bool, limits: array{max_files: int, max_size_mb: int, formats: list<string>}}|null}, request_id: string}';

    public const CATEGORY = [
        'id' => 12,
        'parent_id' => 3,
        'name' => ['ar' => 'هواتف ذكية', 'en' => 'Smartphones'],
        'image_url' => self::IMAGE_URL,
        'position' => 2,
        'is_hidden' => false,
        'is_hidden_by_parent' => false,
        'is_restricted' => false,
    ];

    public const CATEGORY_HIDDEN = [
        'id' => 12,
        'parent_id' => 3,
        'name' => ['ar' => 'هواتف ذكية', 'en' => 'Smartphones'],
        'image_url' => self::IMAGE_URL,
        'position' => 2,
        'is_hidden' => true,
        'is_hidden_by_parent' => false,
        'is_restricted' => false,
    ];

    public const CATEGORY_TREE = [
        [
            'id' => 3,
            'parent_id' => null,
            'name' => ['ar' => 'إلكترونيات', 'en' => 'Electronics'],
            'image_url' => self::IMAGE_URL,
            'position' => 1,
            'is_hidden' => false,
            'is_hidden_by_parent' => false,
            'is_restricted' => false,
            'is_restricted_by_parent' => false,
            'can_hold_ads' => false,
            'depth' => 1,
            'children' => [
                [
                    'id' => 12,
                    'parent_id' => 3,
                    'name' => ['ar' => 'هواتف ذكية', 'en' => 'Smartphones'],
                    'image_url' => self::IMAGE_URL,
                    'position' => 1,
                    'is_hidden' => false,
                    'is_hidden_by_parent' => false,
                    'is_restricted' => false,
                    'is_restricted_by_parent' => false,
                    'can_hold_ads' => true,
                    'depth' => 2,
                    'children' => [],
                ],
            ],
        ],
    ];

    public const PUBLIC_CATEGORY_TREE = [
        [
            'id' => 3,
            'parent_id' => null,
            'name' => 'إلكترونيات',
            'path' => '/categories/3-إلكترونيات',
            'seo' => ['title' => 'إلكترونيات', 'description' => 'تصفح إعلانات إلكترونيات على 4deal'],
            'image_url' => self::IMAGE_URL,
            'position' => 1,
            'is_restricted' => false,
            'can_hold_ads' => false,
            'depth' => 1,
            'children' => [
                [
                    'id' => 12,
                    'parent_id' => 3,
                    'name' => 'هواتف ذكية',
                    'path' => '/categories/12-هواتف-ذكية',
                    'seo' => ['title' => 'هواتف ذكية', 'description' => 'تصفح إعلانات هواتف ذكية على 4deal'],
                    'image_url' => self::IMAGE_URL,
                    'position' => 1,
                    'is_restricted' => false,
                    'can_hold_ads' => true,
                    'depth' => 2,
                    'children' => [],
                ],
            ],
        ],
    ];

    public const OPTION = [
        'id' => 31,
        'name' => ['ar' => 'أحمر', 'en' => 'Red'],
        'position' => 1,
        'is_hidden' => false,
    ];

    public const FIELD = [
        'id' => 7,
        'category_id' => 12,
        'field_type' => 'number',
        'label' => ['ar' => 'سنة الصنع', 'en' => 'Year'],
        'placeholder' => ['ar' => 'مثال: 2020', 'en' => 'Example: 2020'],
        'is_required' => true,
        'is_filterable' => true,
        'is_system' => false,
        'is_active' => true,
        'is_hidden' => false,
        'position' => 1,
        'settings' => ['min' => 1990, 'max' => 2026, 'decimals' => 0],
        'inherited_from' => null,
        'options' => [],
    ];

    public const FIELD_HIDDEN = [
        'id' => 7,
        'category_id' => 12,
        'field_type' => 'number',
        'label' => ['ar' => 'سنة الصنع', 'en' => 'Year'],
        'placeholder' => ['ar' => 'مثال: 2020', 'en' => 'Example: 2020'],
        'is_required' => true,
        'is_filterable' => true,
        'is_system' => false,
        'is_active' => true,
        'is_hidden' => true,
        'position' => 1,
        'settings' => ['min' => 1990, 'max' => 2026, 'decimals' => 0],
        'inherited_from' => null,
        'options' => [],
    ];

    public const ADMIN_FIELDS = [
        [
            'id' => 2,
            'category_id' => 3,
            'field_type' => 'single_choice',
            'label' => ['ar' => 'الحالة', 'en' => 'Condition'],
            'placeholder' => ['ar' => null, 'en' => null],
            'is_required' => true,
            'is_filterable' => true,
            'is_system' => false,
            'is_active' => true,
            'is_hidden' => false,
            'position' => 1,
            'settings' => [],
            'inherited_from' => ['id' => 3, 'name' => ['ar' => 'إلكترونيات', 'en' => 'Electronics']],
            'options' => [
                ['id' => 4, 'name' => ['ar' => 'جديد', 'en' => 'New'], 'position' => 1, 'is_hidden' => false],
                ['id' => 5, 'name' => ['ar' => 'مستعمل', 'en' => 'Used'], 'position' => 2, 'is_hidden' => false],
            ],
        ],
        self::FIELD,
    ];

    public const FIELD_TYPES = [
        ['key' => 'short_text', 'name' => 'نص قصير', 'settings' => [], 'can_be_filterable' => false, 'has_options' => false],
        ['key' => 'number', 'name' => 'رقم', 'settings' => ['min', 'max', 'decimals'], 'can_be_filterable' => true, 'has_options' => false],
        ['key' => 'single_choice', 'name' => 'اختيار واحد', 'settings' => [], 'can_be_filterable' => true, 'has_options' => true],
        ['key' => 'video', 'name' => 'فيديو', 'settings' => ['mode', 'max_files', 'max_size_mb'], 'can_be_filterable' => false, 'has_options' => false],
    ];

    public const FORM = [
        'category' => ['id' => 12, 'name' => 'هواتف ذكية', 'can_hold_ads' => true],
        'fields' => [
            [
                'id' => 2,
                'field_type' => 'single_choice',
                'label' => 'الحالة',
                'placeholder' => null,
                'is_required' => true,
                'is_filterable' => true,
                'inherited' => true,
                'options' => [
                    ['id' => 4, 'name' => 'جديد'],
                    ['id' => 5, 'name' => 'مستعمل'],
                ],
            ],
            [
                'id' => 7,
                'field_type' => 'number',
                'label' => 'سنة الصنع',
                'placeholder' => 'مثال: 2020',
                'is_required' => true,
                'is_filterable' => true,
                'inherited' => false,
                'settings' => ['min' => 1990, 'max' => 2026, 'decimals' => 0],
            ],
        ],
        'gallery' => [
            'field_id' => 1,
            'label' => 'الصور',
            'is_required' => false,
            'limits' => ['max_files' => 10, 'max_size_mb' => 5, 'formats' => ['jpg', 'png', 'webp']],
        ],
    ];

    public const CATEGORY_OK = ['success' => true, 'data' => self::CATEGORY, 'request_id' => self::REQUEST_ID];

    public const CATEGORY_HIDDEN_OK = ['success' => true, 'data' => self::CATEGORY_HIDDEN, 'request_id' => self::REQUEST_ID];

    public const CATEGORY_TREE_OK = ['success' => true, 'data' => self::CATEGORY_TREE, 'request_id' => self::REQUEST_ID];

    public const PUBLIC_CATEGORY_OK = ['success' => true, 'data' => self::PUBLIC_CATEGORY_TREE[0], 'request_id' => self::REQUEST_ID];

    public const PUBLIC_CATEGORY_TREE_OK = ['success' => true, 'data' => self::PUBLIC_CATEGORY_TREE, 'request_id' => self::REQUEST_ID];

    public const OPTION_OK = ['success' => true, 'data' => self::OPTION, 'request_id' => self::REQUEST_ID];

    public const FIELD_OK = ['success' => true, 'data' => self::FIELD, 'request_id' => self::REQUEST_ID];

    public const FIELD_HIDDEN_OK = ['success' => true, 'data' => self::FIELD_HIDDEN, 'request_id' => self::REQUEST_ID];

    public const ADMIN_FIELDS_OK = ['success' => true, 'data' => self::ADMIN_FIELDS, 'request_id' => self::REQUEST_ID];

    public const FIELD_TYPES_OK = ['success' => true, 'data' => self::FIELD_TYPES, 'request_id' => self::REQUEST_ID];

    public const FORM_OK = ['success' => true, 'data' => self::FORM, 'request_id' => self::REQUEST_ID];

    public const CATEGORIES_REORDERED = ['success' => true, 'data' => null, 'message' => 'تمت إعادة ترتيب الأقسام.', 'request_id' => self::REQUEST_ID];

    public const CATEGORY_REMOVED = ['success' => true, 'data' => null, 'message' => 'تم حذف القسم.', 'request_id' => self::REQUEST_ID];

    public const FIELDS_REORDERED = ['success' => true, 'data' => null, 'message' => 'تمت إعادة ترتيب الحقول.', 'request_id' => self::REQUEST_ID];

    public const OPTIONS_REORDERED = ['success' => true, 'data' => null, 'message' => 'تمت إعادة ترتيب الخيارات.', 'request_id' => self::REQUEST_ID];
}
