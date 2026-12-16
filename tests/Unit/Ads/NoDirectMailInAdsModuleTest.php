<?php

namespace Tests\Unit\Ads;

use PHPUnit\Framework\TestCase;

/**
 * TC-E11-02-06: the Ads module tells owners through notifications, never by calling the mailer.
 */
class NoDirectMailInAdsModuleTest extends TestCase
{
    public function test_t_c_e11_02_06_no_mail_to_call_left_in_the_ads_module(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/modules/Ads', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'Mail::to(')) {
                $found[] = $file->getPathname();
            }
        }

        $this->assertSame([], $found);
    }
}
