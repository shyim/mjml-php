<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\NativeCssInliner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeCssInlinerTest extends TestCase
{
    public function testCascadeResolvesSpecificityImportanceAndReplacementOrder(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';
        $css = '#x{color:blue;padding:2px}.x{color:red!important;width:20px;padding:1px}.x{width:30px}';

        self::assertSame('color: red!important; width: 30px; padding: 2px;', $this->style(NativeCssInliner::convert($html, $css)));
    }

    public function testIdSpecificityOutranksAnyNumberOfClasses(): void
    {
        $html = '<html><body><div id="x" class="a b c d e f g h i j k">Hi</div></body></html>';

        self::assertSame('color: blue;', $this->style(NativeCssInliner::convert($html, '#x{color:blue}.a.b.c.d.e.f.g.h.i.j.k{color:red}')));
    }

    public function testInlineValuesWinAgainstNormalRulesAndKeepDuplicatePosition(): void
    {
        $html = '<html><body><div id="x" class="x" style="color:blue;padding:1px;color:green;Color:orange">Hi</div></body></html>';

        self::assertSame('width: 20px; color: green; padding: 1px; Color: orange;', $this->style(NativeCssInliner::convert($html, '.x{color:red;width:20px}')));
    }

    public function testEqualSpecificityImportantRulesKeepTheLaterValue(): void
    {
        $html = '<html><body><div id="x" class="x y">Hi</div></body></html>';

        self::assertSame('padding: 1px; color: green!important;', $this->style(NativeCssInliner::convert($html, '.x{color:red!important;padding:1px}.y{color:blue}.x{color:green!important}')));
    }

    public function testAllSelectorsAreResolvedBeforeStylesAreMutated(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';

        self::assertSame('color: red;', $this->style(NativeCssInliner::convert($html, '.x{color:red}[style]{padding:2px}')));
    }

    public function testEmptyAndUnmatchedRulesDoNotRewriteExistingStyles(): void
    {
        $html = '<!doctype html><html><body><div id="x" class="x" style="color:red;color:blue;">Hi</div></body></html>';

        self::assertSame('color:red;color:blue;', $this->style(NativeCssInliner::convert($html, '.missing{color:green}.x{}')));
    }

    public function testInvalidAndIgnoredPseudoSelectorsDoNotPreventOtherRules(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';

        self::assertSame('color: blue;', $this->style(NativeCssInliner::convert($html, '???{color:red}.x:hover{color:green}.x::before{content:"x"}.x{color:blue}')));
    }

    public function testUnicodeDoctypeAndDocumentCommentsAreSerializedExactly(): void
    {
        $html = '<!--before--><!DOCTYPE html><html><body><div id="x" class="x">é 中文 😀</div></body></html><!--after-->';

        self::assertSame("<!DOCTYPE html>\n<!--before--><!--after-->\n<html><body><div id=\"x\" class=\"x\" style=\"color: red;\">é 中文 😀</div></body></html>", NativeCssInliner::convert($html, '.x{color:red}'));
    }

    public function testOriginalPropertyOrderIsCollectedBeforeConversion(): void
    {
        $order = [];
        $cache = [];
        NativeCssInliner::convert('<html><body><div id="x" class="x" style="COLOR:blue;padding:1px;COLOR:green">Hi</div></body></html>', '.x{width:20px}', $order, $cache);

        self::assertSame([[], [], ['color', 'padding', 'color']], $order);
        self::assertSame([['COLOR', 'blue'], ['padding', '1px'], ['COLOR', 'green']], $cache['COLOR:blue;padding:1px;COLOR:green']);
    }

    public function testDeclarationAndDocumentStateDoesNotLeakAcrossConversions(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';
        $red = NativeCssInliner::convert($html, '.x{color:red}');

        self::assertSame('color: blue;', $this->style(NativeCssInliner::convert($html, '.x{color:blue}')));
        self::assertSame($red, NativeCssInliner::convert($html, '.x{color:red}'));
    }

    public function testCommentOnlyDocumentRetainsTheEmptyDocumentException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to get HTML from empty document.');

        NativeCssInliner::convert('<!--only-->', '.x{color:red}');
    }

    private function style(string $html): string
    {
        $document = new \DOMDocument();
        $document->loadHTML($html);

        return $document->getElementById('x')?->getAttribute('style') ?? '';
    }

    #[DataProvider('importantRules')]
    public function testImportantRulesOnlyLoseToImportantInlineValues(string $inline, string $expected): void
    {
        $html = '<html><body><div id="x" class="x" style="' . $inline . '">Hi</div></body></html>';

        self::assertSame($expected, $this->style(NativeCssInliner::convert($html, '.x{color:red !important}')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function importantRules(): iterable
    {
        yield 'normal inline value' => ['color:blue;padding:1px', 'color: red !important; padding: 1px;'];
        yield 'important inline value' => ['color:blue !important;padding:1px', 'color: blue !important; padding: 1px;'];
        yield 'important inline value followed by a normal one' => ['color:blue !important;color:green', 'color: blue !important;'];
    }
}
