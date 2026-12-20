<?php

namespace Tests\Unit\Support;

use App\Support\Markdown\SafeMarkdown;
use PHPUnit\Framework\TestCase;

class SafeMarkdownTest extends TestCase
{
    public function test_markdown_becomes_html(): void
    {
        $this->assertSame('<p>a <strong>b</strong> <a href="https://example.com">c</a></p>', (new SafeMarkdown)->toHtml('a **b** [c](https://example.com)'));
    }

    public function test_scripts_raw_html_and_unsafe_links_are_removed(): void
    {
        $html = (new SafeMarkdown)->toHtml("<script>alert(1)</script>\n\n<img src=x onerror=alert(1)>\n\n[a](javascript:alert(1)) [b](JaVaScRiPt:alert(1)) [c](vbscript:x) [d](data:text/html;base64,AA==)");

        $this->assertDoesNotMatchRegularExpression('/<script|<img|onerror|javascript:|vbscript:|data:text/i', $html);
    }
}
