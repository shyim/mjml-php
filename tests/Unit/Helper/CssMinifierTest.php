<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Helper\TemplateSyntax;
use PHPUnit\Framework\TestCase;

final class CssMinifierTest extends TestCase
{
    public function testMinifyCompactsCssAndDiscardsComments(): void
    {
        $css = <<<'CSS'
        /* discard me */
        /*! license */
        .a, .b {
          color: red;
          margin: 0px 10px !important;
          background: url("a, b.png");
        }
        .empty { }
        @import url("theme.css");
        CSS;

        self::assertSame(
            '/*! license */.a, .b{color:red;margin:0px 10px!important;background:url("a, b.png")}@import url("theme.css");',
            CssMinifier::minify($css, TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testMinifyNormalizesValuesAndParens(): void
    {
        $css = '.a { margin: 0px  10px; font-family: "Open Sans", Arial; background: rgba(0, 0, 0, 0.5); border-radius: 10px / 20px; }';

        self::assertSame(
            '.a{margin:0px 10px;font-family:"Open Sans",Arial;background:rgba(0,0,0,0.5);border-radius:10px/20px}',
            CssMinifier::minify($css, TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testMinifyPreservesTemplateTokensInBlockAndDeclarations(): void
    {
        $css = '.title { color: {{ primaryColor }}; font-weight: [[ fontWeight ]]; } {{ block }}';

        self::assertSame(
            '.title{color:{{ primaryColor }};font-weight:[[ fontWeight ]]}{{ block }}',
            CssMinifier::minify($css, TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testMinifyPreservesCustomTemplateSyntax(): void
    {
        $syntaxes = [['prefix' => '<<', 'suffix' => '>>']];
        $css = '.title { color: << primaryColor >>; margin: 0px; }';

        self::assertSame(
            '.title{color:<< primaryColor >>;margin:0px}',
            CssMinifier::minify($css, $syntaxes),
        );
    }

    public function testMinifyStyleAttribute(): void
    {
        self::assertSame(
            'color:{{ primaryColor }};font-weight:bold;margin:0px 10px!important',
            CssMinifier::minifyStyleAttribute(
                'color: {{ primaryColor }}; font-weight: bold; margin: 0px 10px !important;',
                TemplateSyntax::defaultSyntaxes(),
            ),
        );
    }

    public function testMinifyStyleAttributePreservesStandaloneBlockToken(): void
    {
        self::assertSame(
            '{{ block }}',
            CssMinifier::minifyStyleAttribute('{{ block }}', TemplateSyntax::defaultSyntaxes()),
        );
    }
}
