<?php

namespace Modules\Settings;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\AuditLogger;
use Modules\Settings\Models\Setting;

/**
 * Reads defaults from the registry and changed values from the database through the failover cache.
 */
class Settings
{
    public const CACHE_KEY = 'settings.changed';

    public function __construct(private AuditLogger $audit) {}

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
            $setting = Setting::firstOrNew(['key' => $key]);
            $old = $setting->exists ? $setting->value : $definition->default;
            $setting->fill(['value' => $value, 'updated_by' => $actor?->getAuthIdentifier()])->save();

            $this->audit->log('setting.changed', $setting, ['key' => $key, 'value' => $old], ['key' => $key, 'value' => $value], actor: $actor);
        });

        Cache::store('failover')->forget(self::CACHE_KEY);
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
        return Cache::store('failover')->rememberForever(
            self::CACHE_KEY,
            fn () => Setting::all()->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])->all()
        );
    }

    private function definition(string $key): SettingDefinition
    {
        return SettingsRegistry::find($key) ?? throw new ApiException(ErrorCode::SettingsUnknownKey);
    }
}
