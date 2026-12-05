<?php

namespace Modules\Identity\Support;

use Carbon\CarbonInterface;

final readonly class TokenPair
{
    public function __construct(
        public string $accessToken,
        public int $expiresIn,
        public string $refreshToken,
        public CarbonInterface $refreshExpiresAt,
    ) {}
}
