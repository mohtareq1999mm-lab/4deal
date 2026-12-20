<?php

namespace App\Support\Search;

use GuzzleHttp\Client as HttpClient;
use Meilisearch\Client;

/**
 * The Meilisearch client for visitor searches and the health check: it gives up after about 2 seconds (Epic 7 D21),
 * so a hung engine never holds a request. Index jobs use Scout's own client, which may wait longer.
 */
final class SearchEngineClient
{
    public const TIMEOUT_SECONDS = 2;

    public static function make(): Client
    {
        return new Client(
            (string) config('scout.meilisearch.host'),
            config('scout.meilisearch.key'),
            new HttpClient(['timeout' => self::TIMEOUT_SECONDS, 'connect_timeout' => self::TIMEOUT_SECONDS, 'http_errors' => false]),
        );
    }
}
