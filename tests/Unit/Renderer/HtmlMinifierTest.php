<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\Renderer\HtmlMinifier;
use MjmlPHP\Renderer\Minify\AttributeProcessor;
use MjmlPHP\Renderer\Minify\HtmlSerializer;
use MjmlPHP\Renderer\Minify\HtmlTreeParser;
use MjmlPHP\Renderer\Minify\WhitespaceCollapser;
use PHPUnit\Framework\TestCase;

final class HtmlMinifierTest extends TestCase
{
    public function testMinifyCompactsMarkupCssAttributesAndComments(): void
    {
        $html = '<div class="" id="" data-x="" style="color: {{ c }}; margin: 0px 10px !important;">'
            . '  <p>Hello   <b>world</b></p>  <!-- remove me -->  '
            . '<!--[if mso]><table><tr><td>x</td></tr></table><![endif]-->  <!-- noindex --></div>';

        self::assertSame(
            '<div data-x style="color:{{ c }};margin:0px 10px!important">'
            . ' <p>Hello <b>world</b></p>  '
            . '<!--[if mso]><table><tr><td>x</td></tr></table><![endif]--> <!-- noindex -->'
            . '</div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testRepeatedStylesKeepIgnoredRegionsUntouched(): void
    {
        $html = '<div style="color: red;"><!-- htmlmin:ignore --><b style="color: red;"> raw </b><!-- htmlmin:ignore --><span style="color: red;">x</span></div>';

        self::assertSame(
            '<div style="color:red"><b style="color: red;"> raw </b><span style="color:red">x</span></div>',
            HtmlMinifier::minify($html, true, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testRepeatedStylesRespectSyntaxAndOptionsOnEveryCall(): void
    {
        $html = '<div style="value: << a / b >>; padding: 1px;"><span style="value: << a / b >>; padding: 1px;">x</span></div>';
        $custom = [['prefix' => '<<', 'suffix' => '>>']];

        self::assertSame(
            '<div style="value:<< a / b >>;padding:1px"><span style="value:<< a / b >>;padding:1px">x</span></div>',
            HtmlMinifier::minify($html, true, [], $custom),
        );
        self::assertSame(
            '<div style="value:<< a/b >>;padding:1px"><span style="value:<< a/b >>;padding:1px">x</span></div>',
            HtmlMinifier::minify($html, true, [], TemplateSyntax::defaultSyntaxes()),
        );
        self::assertSame($html, HtmlMinifier::minify($html, true, ['minifyCss' => false], $custom));
    }

    public function testRepeatedStylesCanNormalizeToEmptyStrings(): void
    {
        self::assertSame(
            '<div><span>x</span></div>',
            HtmlMinifier::minify('<div style="color: ;"><span style="color: ;">x</span></div>', true, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testRemovesQuotesThatAreNotNeeded(): void
    {
        self::assertSame(
            '<p class=a title="b c" data-x="1=2" hidden>x</p>',
            HtmlMinifier::minify('<p class="a" title="b c" data-x="1=2" hidden="">x</p>', true, ['removeAttributeQuotes' => true], []),
        );
    }

    public function testRemovesRedundantAttributes(): void
    {
        self::assertSame(
            '<link rel="stylesheet" href="a.css"><form><input name="a"><button type="reset">x</button></form><script src="a.js" charset="utf-8"></script><script>a</script>',
            HtmlMinifier::minify(
                '<link rel="stylesheet" type="text/css" media="all" href="a.css"><form method="GET"><input type="text" name="a"><button type="reset">x</button></form>'
                . '<script src="a.js" charset="utf-8"></script><script type="text/javascript" charset="utf-8">a</script>',
                true,
                ['removeRedundantAttributes' => true],
                [],
            ),
        );
    }

    public function testMergesStylesOfTheSameMedia(): void
    {
        self::assertSame(
            '<style>a{color:red}b{color:red}</style><style media="print">c{color:red}</style><style>@import url(x.css);</style>',
            HtmlMinifier::minify(
                '<style>a{color:red}</style><style media="print">c{color:red}</style><style>@import url(x.css);</style><style type="text/css" media="all">b{color:red}</style>',
                true,
                ['mergeStyles' => true],
                [],
            ),
        );
    }

    public function testMinifiesConditionalCommentsWithoutClosingTheirTags(): void
    {
        self::assertSame(
            '<!--[if mso | IE]><table align="center" style="width:1px"><tr><td> <v:fill type="tile" /><![endif]--><p>x</p><!--[if mso | IE]></td></tr></table><![endif]-->',
            HtmlMinifier::minify(
                '<!--[if mso | IE]><table  align="center" class="" style="width: 1px;"><tr><td>  <v:fill type="tile" /><![endif]--><p>x</p><!--[if mso | IE]></td></tr></table><![endif]-->',
                true,
                ['minifyConditionalComments' => true],
                [],
            ),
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
            '<div class style="color: red;">x</div>',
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

    public function testEmptyAttributesCollapseToBareAttributes(): void
    {
        $html = '<img src="x.png" alt="" data-empty="">';

        self::assertSame(
            '<img src="x.png" alt data-empty>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testHtmlnanoAttributeNormalizationSortingAndBooleanCollapse(): void
    {
        $html = '<div class="z  a b a" data-x="" style="color: red;">x</div><input checked="checked" alt="">';

        self::assertSame(
            '<div class="a b z" data-x style="color:red">x</div><input checked alt>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testListAttributesAndImportantWhitespaceMatchHtmlnano(): void
    {
        $html = '<div class="  z   a  " rel="b  a" style="margin: 0px 10px !important;">x</div>';

        self::assertSame(
            '<div class="a z" rel="a b" style="margin:0px 10px!important">x</div>',
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testExtractedStagesPreserveTreeMutationsAndSerialization(): void
    {
        $nodes = HtmlTreeParser::parse('<basefont><br><div CLASS="z a a" data-caption="a &quot;b&quot;" hidden="hidden">  hello   world  </div>');
        WhitespaceCollapser::collapse($nodes, 'conservative');
        AttributeProcessor::sortLists($nodes, 'alphabetical');
        AttributeProcessor::process($nodes, [], false);

        self::assertSame(
            '<basefont></basefont><br><div class="a z" data-caption="a &quot;b&quot;" hidden> hello world </div>',
            HtmlSerializer::serialize($nodes),
        );
    }

    public function testJsonAndMetaRefreshMinificationFollowAttributeNormalization(): void
    {
        $html = '<meta HTTP-EQUIV="REFRESH" content=" 10.5 ; URL = \'/next\'">'
            . '<script TYPE="APPLICATION/LD+JSON">{ "message": "a / b", "count": 1 }</script>';

        self::assertSame(
            '<meta http-equiv="REFRESH" content="10; URL=\'/next\'">'
            . '<script type="application/ld+json">{"message":"a / b","count":1}</script>',
            HtmlMinifier::minify($html, true, [], TemplateSyntax::defaultSyntaxes()),
        );
    }

    public function testWhitespaceTrimmingUsesJavaScriptSemantics(): void
    {
        self::assertSame('text', WhitespaceCollapser::trim("\u{FEFF}\u{00A0} text \u{00A0}\u{FEFF}"));
    }

    public function testConditionalCommentWhitespaceIsPreserved(): void
    {
        $html = "<div><!--[if mso]><table>\n  <tr>\n</table><![endif]--></div>";

        self::assertSame(
            $html,
            HtmlMinifier::minify($html, false, [], TemplateSyntax::defaultSyntaxes()),
        );
    }
}
