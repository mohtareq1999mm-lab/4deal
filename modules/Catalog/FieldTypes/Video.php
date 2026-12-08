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

    /** Mode is required on add; an update merges onto the stored settings, so it stays set. */
    public function settingsRules(): array
    {
        return ['mode' => ['required', Rule::in(self::MODES)]] + parent::settingsRules();
    }

    /** Mirrors the range of the default_max_videos_per_ad setting. */
    protected function filesCeiling(): int
    {
        return 10;
    }

    /** Mirrors the range of the max_video_size_mb setting. */
    protected function sizeCeiling(): int
    {
        return 200;
    }
}
