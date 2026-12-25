<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\HtmlFormatter;
use PHPUnit\Framework\TestCase;

final class HtmlFormatterTest extends TestCase
{
    public function testBeautifyIndentsBlockElementsAndKeepsInlineContent(): void
    {
        $html = '<!doctype html><html><body><div><p>Hello <b>world</b></p><br></div><!-- keep --></body></html>';

        $expected = <<<'HTML'
        <!doctype html>
        <html>
          <body>
            <div>
              <p>Hello <b>world</b></p>
              <br>
            </div>
            <!-- keep -->
          </body>
        </html>

        HTML;

        self::assertSame($expected, HtmlFormatter::beautify($html));
    }

    public function testBeautifyPreservesContentBeforeDoctype(): void
    {
        $html = "prefix\n<!doctype html><html><body><p>x</p></body></html>";

        $result = HtmlFormatter::beautify($html);

        self::assertStringStartsWith("prefix\n<!doctype html>\n<html>\n  <body>\n    <p>x</p>", $result);
    }

    public function testBeautifyPreservesRawPreAndStyleContent(): void
    {
        $html = '<div><pre>  a' . "\n" . ' b</pre><style>body { color: red; }</style></div>';

        $result = HtmlFormatter::beautify($html);

        self::assertStringContainsString("  <pre>  a\n b</pre>", $result);
        self::assertStringContainsString("<style>\nbody { color: red; }\n  </style>", $result);
    }

    public function testBeautifyPreservesConditionalComments(): void
    {
        $html = '<!--[if mso]><table><tr><td>x</td></tr></table><![endif]--><div>y</div>';

        $result = HtmlFormatter::beautify($html);

        self::assertStringStartsWith(
            "<!--[if mso]><table><tr><td>x</td></tr></table><![endif]-->\n<div>y</div>",
            $result,
        );
    }

    public function testBeautifyStripsHtmlminIgnoreMarkers(): void
    {
        $html = '<div><!-- htmlmin:ignore -->x<!-- htmlmin:ignore --></div>';

        $result = HtmlFormatter::beautify($html);

        self::assertStringNotContainsString('htmlmin:ignore', $result);
        self::assertStringContainsString('<div>x</div>', $result);
    }
}
