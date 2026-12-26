<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Renderer\HeadStyleBuilder;
use PHPUnit\Framework\TestCase;

final class HeadStyleBuilderTest extends TestCase
{
    public function testEmptySourcesEmitNoStyleTags(): void
    {
        $builder = new HeadStyleBuilder();
        $context = new GlobalContext();

        self::assertSame('', $builder->buildMediaQueriesTags($context, true));
        self::assertSame('', $builder->buildStyleFromComponents($context));
        self::assertSame('', $builder->buildStyleFromTags($context));
    }

    public function testMediaGroupingPreservesExactWhitespaceAndOverwriteOrder(): void
    {
        $context = new GlobalContext();
        $context->setBreakpoint('600px');
        $context->addMediaQuery('a', '{width:50%}');
        $context->addMediaQuery('b', '{width:100%}');
        $context->addMediaQuery('a', '{width:100%}');
        $expected = "\n    <style type=\"text/css\">\n"
            . "      @media only screen and (min-width:600px) {\n"
            . "        .a, .b {width:100%}\n"
            . "      }\n    </style>\n"
            . "    <style media=\"screen and (min-width:600px)\">\n"
            . "      .moz-text-html .a, .moz-text-html .b {width:100%}\n"
            . "    </style>\n\n";

        self::assertSame($expected, (new HeadStyleBuilder())->buildMediaQueriesTags($context));
    }

    public function testPrinterAndOwaBlocksFollowScreenStyles(): void
    {
        $context = new GlobalContext();
        $context->addMediaQuery('a', '{width:100%}');
        $context->setForceOWADesktop(true);
        $builder = new HeadStyleBuilder();
        $screen = $builder->buildMediaQueriesTags($context);
        $withPrint = $builder->buildMediaQueriesTags($context, true);
        $owa = "<style type=\"text/css\">\n[owa] .a {width:100%}\n</style>";
        $print = "    <style type=\"text/css\">\n      @media only print {\n        .a {width:100%}\n      }\n    </style>\n";

        self::assertStringEndsWith($owa, $screen);
        self::assertSame(substr($screen, 0, -strlen($owa)) . $print . $owa, $withPrint);
    }

    public function testCallbacksUseOneLateBreakpointAndKeepSourceOrder(): void
    {
        $calls = [];
        $context = new GlobalContext();
        $context->addHeadStyle('named', static function (string $breakpoint) use (&$calls): string {
            $calls[] = 'named:' . $breakpoint;

            return '.named{width:' . $breakpoint . '}';
        });
        $context->addComponentHeadStyle(static function (string $breakpoint) use (&$calls, $context): string {
            $calls[] = 'component:' . $breakpoint;
            $context->setBreakpoint('900px');

            return '.component{width:' . $breakpoint . '}';
        });
        $context->addComponentHeadStyle(static function (string $breakpoint) use (&$calls): string {
            $calls[] = 'empty:' . $breakpoint;

            return '';
        });
        $context->setBreakpoint('700px');
        $result = (new HeadStyleBuilder())->buildStyleFromComponents($context);

        self::assertSame("    <style type=\"text/css\">\n.component{width:700px}\n.named{width:700px}\n    </style>", $result);
        self::assertSame(['component:700px', 'empty:700px', 'named:700px'], $calls);
        self::assertSame('900px', $context->getBreakpoint());
    }

    public function testTagStylesRetainEmptyBlocksAndRawWhitespace(): void
    {
        $context = new GlobalContext();
        $context->addStyle('');
        $context->addStyle(' .a { color:red; } ');
        $context->addStyle('0');

        self::assertSame("    <style type=\"text/css\">\n\n .a { color:red; } \n0\n    </style>", (new HeadStyleBuilder())->buildStyleFromTags($context));
    }
}
