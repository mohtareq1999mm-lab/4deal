<?php

namespace Modules\Catalog\FieldTypes;

use Illuminate\Validation\Rule;

class Video extends MediaFieldType
{
    public const MODES = ['upload', 'link', 'both'];

    public function key(): string
    {
        return 'video';
    }

    public function settings(): array
    {
        return ['mode', 'max_files', 'max_size_mb'];
    }

    public function settingsRules(): array
    {
        return ['mode' => ['nullable', Rule::in(self::MODES)]] + parent::settingsRules();
    }

    protected function filesCeiling(): int
    {
        return 10;
    }

    protected function sizeCeiling(): int
    {
        return 200;
    }
}
