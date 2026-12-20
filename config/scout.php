<?php

/*
|--------------------------------------------------------------------------
| Laravel Scout (Epic 7, D1, D3, D5)
|--------------------------------------------------------------------------
|
| Meilisearch is the only engine. `SCOUT_DRIVER=null` switches search off (tests that do not search use it).
| Index updates run on the queue (default connection: failover) and only after the database commit.
*/

return [

    'driver' => env('SCOUT_DRIVER', 'meilisearch'),

    'prefix' => env('SCOUT_PREFIX', ''),

    'queue' => env('SCOUT_QUEUE', true),

    'after_commit' => true,

    'chunk' => [
        'searchable' => 500,
        'unsearchable' => 500,
    ],

    'soft_delete' => false,

    'identify' => false,

    /*
    | Index jobs: 5 tries with a growing backoff in seconds (D5). A final failure lands in `failed_jobs`
    | and sends the failed-job alert (AppServiceProvider listens to JobFailed).
    */
    'jobs' => [
        'tries' => 5,
        'backoff' => [10, 30, 120, 600],
    ],

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
        'key' => env('MEILISEARCH_KEY'),
        'index-settings' => [
            'ads' => [
                'searchableAttributes' => ['title', 'fields_text', 'options_text', 'description'],
                'filterableAttributes' => [
                    'category_id', 'category_ids', 'area_id', 'governorate_id',
                    'price', 'published_at', 'expires_at', 'is_featured', 'placement_rank', 'fields',
                ],
                'sortableAttributes' => [
                    'published_at', 'price', 'is_featured', 'placement_rank', 'placement_order', 'good_review_count', 'rating_average',
                ],
            ],
        ],
    ],

];
