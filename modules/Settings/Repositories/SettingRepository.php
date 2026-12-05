<?php

namespace Modules\Settings\Repositories;

use Modules\Settings\Models\Setting;

interface SettingRepository
{
    /**
     * Every stored (changed) setting, keyed by setting key.
     *
     * @return array<string, mixed>
     */
    public function valuesByKey(): array;

    public function findOrNew(string $key): Setting;

    public function store(Setting $setting, mixed $value, int|string|null $updatedBy): Setting;
}
