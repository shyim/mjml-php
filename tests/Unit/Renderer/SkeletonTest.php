<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Renderer\Skeleton;

final class SkeletonTest extends TestCase
{
    /**
     * @return iterable<string, array{GlobalContext, int}>
     */
    public static function styleCountProvider(): iterable
    {
        // Base case: default context produces 1 style tag (the base reset styles)
        yield 'default context' => [new GlobalContext(), 1];

        // componentsHeadStyle adds 1 extra style tag
        $ctx = new GlobalContext();
        $ctx->addComponentHeadStyle(static fn(string $breakpoint): string => '.custom-component-1 .custom-child { background: red; }');
        yield 'with componentsHeadStyle' => [$ctx, 2];

        // headStyle adds 1 extra style tag
        $ctx = new GlobalContext();
        $ctx->addHeadStyle('custom-component', static fn(string $breakpoint): string => '.custom-component .custom-child { background: orange; }');
        yield 'with headStyle' => [$ctx, 2];

        // componentsHeadStyle + headStyle are combined into 1 style tag
        $ctx = new GlobalContext();
        $ctx->addComponentHeadStyle(static fn(string $breakpoint): string => '.custom-component-1 .custom-child { background: yellow; }');
        $ctx->addHeadStyle('custom-component', static fn(string $breakpoint): string => '.custom-component .custom-child { background: green; }');
        yield 'with componentsHeadStyle and headStyle' => [$ctx, 2];

        // style array adds 1 extra style tag
        $ctx = new GlobalContext();
        $ctx->addStyle('#title { background: blue; }');
        yield 'with styles' => [$ctx, 2];

        // All three together: componentsHeadStyle+headStyle combined + styles = 2 extra
        $ctx = new GlobalContext();
        $ctx->addComponentHeadStyle(static fn(string $breakpoint): string => '.custom-component-1 .custom-child { background: purple; }');
        $ctx->addHeadStyle('custom-component', static fn(string $breakpoint): string => '.custom-component .custom-child { background: black; }');
        $ctx->addStyle('#title { background: white; }');
        yield 'with all style sources' => [$ctx, 3];
    }

    public function testLazyStyleSourcesRemainOrderedBeforeRawHeadContent(): void
    {
        $calls = 0;
        $context = new GlobalContext();
        $context->addMediaQuery('column', '{width:100%}');
        $context->addHeadStyle('named', static fn(string $breakpoint): string => '.named{width:' . $breakpoint . '}');
        $context->addStyle('.tagged{color:red}');
        $context->addComponentHeadStyle(static function (string $breakpoint) use ($context, &$calls): string {
            $calls++;
            $context->addHeadRaw('<meta name="lazy-style" content="' . $breakpoint . '">');

            return '.component{width:' . $breakpoint . '}';
        });
        $context->setBreakpoint('700px');
        $html = (new Skeleton())->build('<main>Body</main>', $context, new MjmlOptions());
        $previous = -1;
        foreach (['@media only screen', '.component{width:700px}', '.named{width:700px}', '.tagged{color:red}', '<meta name="lazy-style" content="700px">', '<main>Body</main>'] as $part) {
            $position = strpos($html, $part);
            self::assertNotFalse($position);
            self::assertGreaterThan($previous, $position);
            $previous = $position;
        }
        self::assertSame(1, $calls);
    }

    public function testPreviewIsNotDoubleEscaped(): void
    {
        $context = new GlobalContext();
        $context->setPreview('Preview &lt;text&gt; &amp; more');

        $html = (new Skeleton())->build('', $context, new MjmlOptions());

        self::assertStringContainsString(
            '<div style="display:none;font-size:1px;color:#ffffff;line-height:1px;max-height:0px;max-width:0px;opacity:0;overflow:hidden;">Preview &lt;text&gt; &amp; more</div>',
            $html,
        );
        self::assertStringNotContainsString('&amp;lt;', $html);
        self::assertStringNotContainsString('&amp;amp;', $html);
    }

    #[DataProvider('styleCountProvider')]
    public function testCorrectNumberOfStyleTags(GlobalContext $context, int $expectedStyleCount): void
    {
        $skeleton = new Skeleton();
        $html = $skeleton->build('', $context, new MjmlOptions());

        $dom = new \DOMDocument();
        // Suppress warnings from HTML5 parsing and conditional comments
        @$dom->loadHTML($html, \LIBXML_HTML_NOIMPLIED | \LIBXML_HTML_NODEFDTD);

        $styleTags = $dom->getElementsByTagName('style');

        // The conditional comment style tags (<!--[if mso]> and <!--[if lte mso 11]>)
        // are not parsed by DOMDocument, matching the JS test behavior with cheerio
        self::assertSame($expectedStyleCount, $styleTags->length);
    }

    public function testPrinterSupportEmitsPrintMediaQueryBlock(): void
    {
        $context = new GlobalContext();
        $context->addMediaQuery('col-a', '{ width: 50% !important; max-width: 50%; }');

        $skeleton = new Skeleton();
        $withoutPrinterSupport = $skeleton->build('', $context, new MjmlOptions());
        $withPrinterSupport = $skeleton->build('', $context, new MjmlOptions(printerSupport: true));

        self::assertStringNotContainsString('@media only print', $withoutPrinterSupport);
        self::assertStringContainsString(
            "    <style type=\"text/css\">\n"
            . "      @media only print {\n"
            . "        .col-a { width: 50% !important; max-width: 50%; }\n"
            . "      }\n"
            . "    </style>",
            $withPrinterSupport,
        );
    }

    public function testMediaQueriesWithIdenticalRulesAreGrouped(): void
    {
        $context = new GlobalContext();
        $context->addMediaQuery('col-a', '{ width: 50% !important; max-width: 50%; }');
        $context->addMediaQuery('col-b', '{ width: 50% !important; max-width: 50%; }');
        $context->addMediaQuery('col-c', '{ width: 100% !important; max-width: 100%; }');
        $context->setForceOWADesktop(true);

        $html = (new Skeleton())->build('', $context, new MjmlOptions());

        self::assertStringContainsString(
            '.col-a, .col-b { width: 50% !important; max-width: 50%; }',
            $html,
        );
        self::assertStringContainsString(
            '.moz-text-html .col-a, .moz-text-html .col-b { width: 50% !important; max-width: 50%; }',
            $html,
        );
        self::assertStringContainsString(
            '[owa] .col-a, .col-b { width: 50% !important; max-width: 50%; }',
            $html,
        );
        self::assertStringContainsString(
            '.col-c { width: 100% !important; max-width: 100%; }',
            $html,
        );
    }

    public function testForceOWADesktopAddsPrefixedMediaQueries(): void
    {
        $context = new GlobalContext();
        $context->addMediaQuery('col-a', '{ width: 50% !important; max-width: 50%; }');

        $withoutOwa = (new Skeleton())->build('', $context, new MjmlOptions());
        self::assertStringNotContainsString('[owa]', $withoutOwa);

        $context->setForceOWADesktop(true);
        $withOwa = (new Skeleton())->build('', $context, new MjmlOptions());
        self::assertStringContainsString('[owa] .col-a { width: 50% !important; max-width: 50%; }', $withOwa);
    }
}
