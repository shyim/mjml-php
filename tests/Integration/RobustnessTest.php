<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class RobustnessTest extends TestCase
{
    public function testMalformedTemplatesDoNotAccumulateMemory(): void
    {
        $render = static function (): void {
            for ($i = 0; $i < 200; $i++) {
                Mjml::render(self::template('<p>a<b></p>', ''));
            }
            gc_collect_cycles();
        };

        $render();
        $before = memory_get_usage();
        $render();

        self::assertLessThan(200 * 100, memory_get_usage() - $before);
    }

    public function testCallersLibxmlSettingIsKept(): void
    {
        $original = libxml_use_internal_errors();

        try {
            foreach ([true, false] as $setting) {
                libxml_use_internal_errors($setting);
                Mjml::render(self::template('<p>a</p>'));
                self::assertSame($setting, libxml_use_internal_errors());
            }
        } finally {
            libxml_use_internal_errors($original);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function largeContent(): iterable
    {
        yield 'conditional comment' => ['<!--[if mso]>' . str_repeat('<b>x</b>', 200_000) . '<![endif]-->'];
        yield 'PHP code' => ['<?php ' . str_repeat('$a->b; ', 200_000) . '?>'];
        yield 'inline image' => ['<img src="data:image/png;base64,' . str_repeat('QUJD', 400_000) . '">'];
    }

    #[DataProvider('largeContent')]
    public function testLargeContentIsKept(string $content): void
    {
        $html = Mjml::render(self::template($content . '<p>end</p>'))->html;

        self::assertTrue(str_contains($html, $content), 'The large content is missing.');
        self::assertTrue(str_contains($html, '<p style="color: red;">end</p>'), 'The content after it is missing.');
    }

    // Compiled patterns are cached per process, along with whether they use the JIT.
    #[RunInSeparateProcess]
    public function testReachingPcreLimitsThrowsInsteadOfDroppingContent(): void
    {
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '20');

        $this->expectException(MjmlException::class);
        Mjml::render(self::template(str_repeat('<!-- - - -->', 50)));
    }

    private static function template(string $text, string $end = '</mj-section>'): string
    {
        return '<mjml><mj-head><mj-style inline="inline">p { color: red; }</mj-style></mj-head>'
            . "<mj-body><mj-section><mj-column><mj-text>{$text}</mj-text></mj-column>{$end}</mj-body></mjml>";
    }
}
