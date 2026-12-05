<?php

namespace Modules\Settings;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\Cache;
use Modules\Settings\Models\Setting;

/**
 * Reads defaults from the registry and changed values from the database through the failover cache.
 */
class Settings
{
    public const CACHE_KEY = 'settings.changed';

    public function get(string $key): mixed
    {
        $definition = $this->definition($key);
        $changed = $this->changed();

        return array_key_exists($key, $changed) ? $changed[$key] : $definition->default;
    }

    public function set(string $key, mixed $value, ?int $updatedBy = null): void
    {
        $this->definition($key);

        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $updatedBy]);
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
