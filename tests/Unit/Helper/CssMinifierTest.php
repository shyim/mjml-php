<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\CssMinifier;
use MjmlPHP\Helper\TemplateSyntax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CssMinifierTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function styleValues(): iterable
    {
        yield 'simple values' => ['color:red;width:100%;font-size:12.5px;--x:token;', 'color:red;width:100%;font-size:12.5px;--x:token'];
        yield 'ASCII control whitespace' => ["color:\0red\0;value:a\tb\vc\fd\re\nf;", 'color:red;value:a b c d e f'];
        yield 'quotes and functions' => [
            'font-family:"Open Sans", Arial;background:url("/a,b.svg");color:rgb(1, 2, 3);',
            'font-family:"Open Sans",Arial;background:url("/a,b.svg");color:rgb(1,2,3)',
        ];
        yield 'quoted comments remain literal' => ['content:"/*keep*/";color:/* discard */red;', 'content:"/*keep*/";color:red'];
        yield 'function and calc slash handling' => ['background:url(a) / cover;width:calc(100% / 3);', 'background:url(a) /cover;width:calc(100% / 3)'];
        yield 'important and ordinary slashes' => ['color:red !IMPORTANT;margin:0px / 10px;', 'color:red!important;margin:0px/10px'];
        yield 'empty values' => ['color:;width:;', ''];
    }

    #[DataProvider('styleValues')]
    public function testSimpleAndComplexValuesKeepExactNormalization(string $style, string $expected): void
    {
        self::assertSame($expected, CssMinifier::minifyStyleAttribute($style, TemplateSyntax::defaultSyntaxes()));
    }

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
