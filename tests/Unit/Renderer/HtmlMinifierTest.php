<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\Renderer\HtmlMinifier;
use PHPUnit\Framework\TestCase;

final class HtmlMinifierTest extends TestCase
{
    public function testMinifyCompactsMarkupCssAttributesAndComments(): void
    {
        $html = '<div class="" id="" data-x="" style="color: {{ c }}; margin: 0px 10px !important;">'
            . '  <p>Hello   <b>world</b></p>  <!-- remove me -->  '
            . '<!--[if mso]><table><tr><td>x</td></tr></table><![endif]-->  <!-- noindex --></div>';

        self::assertSame(
            '<div data-x="" style="color:{{ c }};margin:0px 10px!important">'
            . '<p>Hello <b>world</b></p>'
            . '<!--[if mso]><table><tr><td>x</td></tr></table><![endif]--><!-- noindex -->'
            . '</div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testKeepCommentsPreservesNormalComments(): void
    {
        $html = '<div><!-- remove me --><!-- keep me --></div>';

        self::assertSame(
            '<div><!-- remove me --><!-- keep me --></div>',
            HtmlMinifier::minify($html, true, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testMinifyCssFalseLeavesCssUntouched(): void
    {
        $html = '<div style="color: {{ c }}; margin: 0px 10px !important;">'
            . '<p>Hello</p></div>';

        self::assertSame(
            '<div style="color: {{ c }}; margin: 0px 10px !important;"><p>Hello</p></div>',
            HtmlMinifier::minify(
                $html,
                false,
                ['minifyCss' => false],
                TemplateSyntax::defaultSyntaxes(),
            ),
        );
    }

    public function testMinifyCssAliasAndRemoveEmptyAttributesCanBeDisabled(): void
    {
        $html = '<div class="" style="color: red;">x</div>';

        self::assertSame(
            '<div class="" style="color: red;">x</div>',
            HtmlMinifier::minify(
                $html,
                false,
                [
                    'minifyCSS' => false,
                    'removeEmptyAttributes' => false,
                    'collapseWhitespace' => false,
                ],
                TemplateSyntax::defaultSyntaxes(),
            ),
        );
    }

    public function testRemoveCommentsOptionOverridesKeepComments(): void
    {
        self::assertSame(
            '<div>x</div>',
            HtmlMinifier::minify(
                '<div><!-- remove -->x</div>',
                true,
                ['removeComments' => true],
                TemplateSyntax::defaultSyntaxes(),
            ),
        );
    }

    public function testHtmlminIgnoreMarkerPairsArePreserved(): void
    {
        $html = '<div><!-- htmlmin:ignore --><span class="">keep   me</span><!-- htmlmin:ignore -->'
            . '<span class="">minify me</span></div>';

        self::assertSame(
            '<div><span class="">keep   me</span><span>minify me</span></div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testUnmatchedHtmlminIgnoreMarkerIsStripped(): void
    {
        $html = '<div><!-- htmlmin:ignore --><span class="">minify me</span></div>';

        self::assertSame(
            '<div><span>minify me</span></div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testPreAndTextareaWhitespaceIsPreserved(): void
    {
        $html = '<pre>  keep   this</pre><div style="color: red;">  a   b  </div>';

        self::assertSame(
            '<pre>  keep   this</pre><div style="color:red"> a b </div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testUnsafeEmptyAttributesAreKept(): void
    {
        $html = '<img src="x.png" alt="" data-empty="">';

        self::assertSame(
            '<img src="x.png" alt="" data-empty="">',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }
}
