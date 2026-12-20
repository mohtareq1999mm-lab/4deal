<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Ads\Services\SitemapService;

#[Signature('sitemap:build')]
#[Description('Write sitemap.xml (an index) and its files to the public disk: live, visible ads and visible categories.')]
class BuildSitemapCommand extends Command
{
    public function handle(SitemapService $sitemap): int
    {
        $this->info($sitemap->build().' URLs written.');

        return self::SUCCESS;
    }
}
