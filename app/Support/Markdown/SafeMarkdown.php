<?php

namespace App\Support\Markdown;

use League\CommonMark\CommonMarkConverter;

/**
 * Epic 8 D15: Markdown written by an Admin (home text blocks, static pages) to HTML that is safe by construction:
 * raw HTML (scripts included) is stripped and unsafe link schemes (`javascript:`, `data:`, `vbscript:`) are dropped.
 */
class SafeMarkdown
{
    public function toHtml(string $markdown): string
    {
        return trim((new CommonMarkConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]))->convert($markdown)->getContent());
    }
}
