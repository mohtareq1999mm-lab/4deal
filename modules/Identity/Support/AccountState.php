<?php

namespace Modules\Identity\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Modules\Identity\Contracts\SessionAccount;

/**
 * Cached "is this account still allowed in" answer, read on every request.
 * Revoke, suspend and deactivate call forget() so the cache is only a safety net.
 */
class AccountState
{
    public static function key(Model $account): string
    {
        return 'account-state:'.$account->getMorphClass().':'.$account->getKey();
    }

    /**
     * @return array{active: bool, valid_after: int}
     */
    public static function of(Model&SessionAccount $account): array
    {
        return Cache::remember(
            self::key($account),
            config('identity.refresh.status_cache_seconds'),
            fn () => [
                'active' => $account->isActive(),
                'valid_after' => $account->tokens_valid_after?->getTimestamp() ?? 0,
            ],
        );
    }

    public static function forget(Model $account): void
    {
        Cache::forget(self::key($account));
    }
}
