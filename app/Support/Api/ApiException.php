<?php

namespace App\Support\Api;

use RuntimeException;

class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly array $errors = [],
        public readonly array $meta = [],
    ) {
        parent::__construct($errorCode->value);
    }
}
