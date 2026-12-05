<?php

namespace Modules\Settings\Repositories;

use Modules\Settings\Models\Setting;

class EloquentSettingRepository implements SettingRepository
{
    public function valuesByKey(): array
    {
        return Setting::all()->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])->all();
    }

    public function findOrNew(string $key): Setting
    {
        return Setting::firstOrNew(['key' => $key]);
    }

    public function store(Setting $setting, mixed $value, int|string|null $updatedBy): Setting
    {
        $setting->fill(['value' => $value, 'updated_by' => $updatedBy])->save();

        return $setting;
    }
}
