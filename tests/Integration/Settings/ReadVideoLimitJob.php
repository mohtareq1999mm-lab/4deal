<?php

namespace Tests\Integration\Settings;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Settings\Settings;

class ReadVideoLimitJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public static mixed $seen = null;

    public function handle(Settings $settings): void
    {
        self::$seen = $settings->get('max_video_size_mb');
    }
}
