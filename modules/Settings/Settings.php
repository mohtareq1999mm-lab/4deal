<?php

namespace Modules\Settings;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Repositories\SettingRepository;
use Throwable;

/**
 * Reads defaults from the registry and changed values from the database through the failover cache.
 */
class Settings
{
    public const CACHE_KEY = 'settings.changed';

    private const CACHE_SECONDS = 600;

    public function __construct(private AuditLogger $audit, private SettingRepository $settings) {}

    public function get(string $key): mixed
    {
        $definition = $this->definition($key);
        $changed = $this->changed();

        return array_key_exists($key, $changed) ? $changed[$key] : $definition->default;
    }

    /**
     * Saves the value and its audit entry in one transaction. No actor means a system job.
     */
    public function set(string $key, mixed $value, (Authenticatable&Model)|null $actor = null): void
    {
        $definition = $this->definition($key);

        DB::transaction(function () use ($key, $value, $actor, $definition): void {
            // Read the stored value, not the cache: the cache may be stale in this process.
            $setting = $this->settings->findOrNew($key);
            $old = $setting->exists ? $setting->value : $definition->default;
            $this->settings->store($setting, $value, $actor?->getAuthIdentifier());

            $this->audit->log('setting.changed', $setting, ['key' => $key, 'value' => $old], ['key' => $key, 'value' => $value], actor: $actor);
        });

        $this->forgetCached();
    }

    /**
     * Clears every store behind the failover store, not only the first one that answers: a stale copy in the
     * database store would come back the next time Redis fails. A store that is down is reported and skipped; the
     * time limit on the cached copy bounds how long a Redis copy that could not be cleared can stay stale.
     */
    private function forgetCached(): void
    {
        foreach (config('cache.stores.failover.stores') as $store) {
            try {
                Cache::store($store)->forget(self::CACHE_KEY);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function publicValues(): array
    {
        $values = [];

        foreach (SettingsRegistry::all() as $key => $definition) {
            if ($definition->public) {
                $values[$key] = $this->get($key);
            }
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function changed(): array
    {
        return Cache::store('failover')->remember(
            self::CACHE_KEY,
            self::CACHE_SECONDS,
            fn () => $this->settings->valuesByKey()
        );
    }

    private function definition(string $key): SettingDefinition
    {
        return SettingsRegistry::find($key) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);
    }
}
