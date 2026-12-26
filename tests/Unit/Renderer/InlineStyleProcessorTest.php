<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\InlineStyleProcessor;
use PHPUnit\Framework\TestCase;

final class InlineStyleProcessorTest extends TestCase
{
    public function testCollectsOriginalPropertyOrderIncludingDuplicatesAndEmptyElements(): void
    {
        $html = '<html><head></head><body><div style="padding:1px;COLOR:blue;padding:2px;"><span style="width:3px;height:4px;">x</span></div></body></html>';

        self::assertSame([[], [], [], ['padding', 'color', 'padding'], ['width', 'height']], InlineStyleProcessor::collectPropertyOrder($html));
    }

    public function testUnmatchedOrEmptyCssReturnsOriginalBytes(): void
    {
        $html = '<!doctype html>\n<html><body><div style="color:red;">x</div></body></html>';

        self::assertSame($html, InlineStyleProcessor::apply($html, '', []));
        self::assertSame($html, InlineStyleProcessor::apply($html, '.absent {color:blue}', []));
    }

    public function testReorderingAndAttributeShortcutsRetainImportantPolicy(): void
    {
        $original = '<html><head></head><body><table class="x" style="font-size:0px;padding:1px;"><tr><td>x</td></tr></table></body></html>';
        $converted = str_replace('font-size:0px;padding:1px;', 'font-size:0px;padding:1px;color:red !important;width:300px;', $original);
        $order = InlineStyleProcessor::collectPropertyOrder($original);
        $result = InlineStyleProcessor::apply($converted, '.x {color:red;width:300px}', [], $order);

        self::assertStringContainsString('style="width: 300px; font-size: 0px; padding: 1px; color: red;" width="300"', $result);
        self::assertStringNotContainsString('!important', $result);

        $preserved = InlineStyleProcessor::apply($converted, '.x {color:red;width:300px}', ['preserveImportant' => true], $order);
        self::assertStringContainsString('color: red !important;', $preserved);
    }

    public function testDisabledShortcutsDoNotChangeUnreorderedMarkup(): void
    {
        $html = '<html><body><table class="x" style="width:300px;height:50px;background-color:red;"><tr><td>x</td></tr></table></body></html>';

        self::assertSame($html, InlineStyleProcessor::apply($html, '.x {color:red}', ['applyWidthAttributes' => false, 'applyHeightAttributes' => false, 'applyAttributesTableElements' => false]));
    }
}
