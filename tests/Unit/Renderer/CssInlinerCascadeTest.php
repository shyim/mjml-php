<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\CssInliner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CssInlinerCascadeTest extends TestCase
{
    public function testCascadeResolvesSpecificityImportanceAndReplacementOrder(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';
        $css = '#x{color:blue;padding:2px}.x{color:red!important;width:20px;padding:1px}.x{width:30px}';

        self::assertSame('width: 30px; padding: 2px; color: red!important;', $this->style($this->inline($html, $css)));
    }

    public function testIdSpecificityOutranksAnyNumberOfClasses(): void
    {
        $html = '<html><body><div id="x" class="a b c d e f g h i j k">Hi</div></body></html>';

        self::assertSame('color: blue;', $this->style($this->inline($html, '#x{color:blue}.a.b.c.d.e.f.g.h.i.j.k{color:red}')));
    }

    public function testInlineValuesWinAgainstNormalRulesAndKeepDuplicatePosition(): void
    {
        $html = '<html><body><div id="x" class="x" style="color:blue;padding:1px;color:green;Color:orange">Hi</div></body></html>';

        self::assertSame('width: 20px; color: blue; padding: 1px; color: green; Color: orange;', $this->style($this->inline($html, '.x{color:red;width:20px}')));
    }

    public function testEqualSpecificityImportantRulesKeepTheLaterValue(): void
    {
        $html = '<html><body><div id="x" class="x y">Hi</div></body></html>';

        self::assertSame('padding: 1px; color: green!important;', $this->style($this->inline($html, '.x{color:red!important;padding:1px}.y{color:blue}.x{color:green!important}')));
    }

    public function testAllSelectorsAreResolvedBeforeStylesAreMutated(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';

        self::assertSame('color: red;', $this->style($this->inline($html, '.x{color:red}[style]{padding:2px}')));
    }

    public function testEmptyAndUnmatchedRulesDoNotRewriteExistingStyles(): void
    {
        $html = '<!doctype html><html><body><div id="x" class="x" style="color:red;color:blue;">Hi</div></body></html>';

        self::assertSame('color:red;color:blue;', $this->style($this->inline($html, '.missing{color:green}.x{}')));
    }

    public function testInvalidAndIgnoredPseudoSelectorsDoNotPreventOtherRules(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';

        self::assertSame('color: blue;', $this->style($this->inline($html, '???{color:red}.x:hover{color:green}.x::before{content:"x"}.x{color:blue}')));
    }

    public function testDeclarationAndDocumentStateDoesNotLeakAcrossConversions(): void
    {
        $html = '<html><body><div id="x" class="x">Hi</div></body></html>';
        $red = $this->inline($html, '.x{color:red}');

        self::assertSame('color: blue;', $this->style($this->inline($html, '.x{color:blue}')));
        self::assertSame($red, $this->inline($html, '.x{color:red}'));
    }

    public function testUnicodeDoctypeAndCommentsStayUntouched(): void
    {
        $html = "<!--before-->\n<!DOCTYPE html><html><body><div id=\"x\" class=\"x\">é 中文 😀 &nbsp;&copy;</div></body></html><!--after-->";

        self::assertSame(str_replace('class="x"', 'class="x" style="color: red;"', $html), $this->inline($html, '.x{color:red}'));
        self::assertSame('<!--only-->', $this->inline('<!--only-->', '.x{color:red}'));
    }

    public function testDisabledShortcutsOnlyRewriteTheStyle(): void
    {
        $html = '<html><body><table id="x" class="x" style="font-size:0px;width:300px !important;"><tr><td>x</td></tr></table></body></html>';
        $options = ['applyWidthAttributes' => false, 'applyHeightAttributes' => false, 'applyAttributesTableElements' => false];

        self::assertSame(
            str_replace('font-size:0px;width:300px !important;', 'color: red; font-size: 0px; width: 300px;', $html),
            CssInliner::inline($html, ['.x {color:red}'], $options),
        );
    }

    private function inline(string $html, string $css): string
    {
        return CssInliner::inline($html, [$css], ['preserveImportant' => true]);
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

        self::assertSame($expected, $this->style($this->inline($html, '.x{color:red !important}')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function importantRules(): iterable
    {
        yield 'normal inline value' => ['color:blue;padding:1px', 'padding: 1px; color: red !important;'];
        yield 'important inline value' => ['color:blue !important;padding:1px', 'padding: 1px; color: blue !important;'];
        yield 'important inline value followed by a normal one' => ['color:blue !important;color:green', 'color: blue !important;'];
    }
}
