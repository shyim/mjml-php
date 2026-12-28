<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\CssInliner;
use PHPUnit\Framework\TestCase;

final class CssInlinerTest extends TestCase
{
    public function testReturnsHtmlUnchangedWhenNothingToDo(): void
    {
        $html = '<div class="red">Hi</div>';

        self::assertSame($html, CssInliner::inline($html, []));
    }

    public function testInlinesProvidedCss(): void
    {
        $html = '<html><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, ['.red { color: red; }']);

        self::assertStringContainsString('<div class="red" style="color: red;">Hi</div>', $result);
    }

    public function testDoesNotApplyStyleTagsByDefault(): void
    {
        $html = '<html><head><style>.red { color: blue; }</style></head><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, ['.red { background: yellow; }']);

        self::assertStringContainsString('<style>.red { color: blue; }</style>', $result);
        self::assertStringNotContainsString('color: blue', (string) preg_replace('/<style[\s\S]*?<\/style>/', '', $result));
        self::assertStringContainsString('background: yellow', $result);
    }

    public function testApplyStyleTagsInlinesStyleBlocksEvenWithoutExtraCss(): void
    {
        $html = '<html><head><style>.red { color: blue; }</style></head><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, [], ['applyStyleTags' => true]);

        self::assertStringContainsString('<div class="red" style="color: blue;">Hi</div>', $result);
        self::assertStringContainsString('<style>.red { color: blue; }</style>', $result);
    }

    public function testRemoveStyleTagsRemovesStyleBlocksEvenWithoutInlineStyles(): void
    {
        $html = '<html><head><style>.red { color: blue; }</style></head><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, [], ['removeStyleTags' => true]);

        self::assertStringNotContainsString('.red { color: blue; }', $result);
        self::assertStringContainsString('Hi', $result);
    }

    public function testConditionalStyleTagsArePreservedWhenRemovingStyleTags(): void
    {
        $html = '<html><head>'
            . '<!--[if mso]><style>.outlook { color: blue; }</style><![endif]-->'
            . '<style>.red { color: blue; }</style>'
            . '</head><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, [], [
            'applyStyleTags' => true,
            'removeStyleTags' => true,
        ]);

        self::assertStringContainsString('<!--[if mso]><style>.outlook { color: blue; }</style><![endif]-->', $result);
        self::assertStringNotContainsString('.red { color: blue; }', $result);
        self::assertStringContainsString('<div class="red" style="color: blue;">Hi</div>', $result);
    }

    public function testDownlevelRevealedContentIsStillInlined(): void
    {
        $html = '<html><head>'
            . '<!--[if !mso]><!--><style>.red { color: blue; }</style><!--<![endif]-->'
            . '</head><body><div class="red">Hi</div></body></html>';

        $result = CssInliner::inline($html, [], ['applyStyleTags' => true]);

        self::assertStringContainsString('<div class="red" style="color: blue;">Hi</div>', $result);
    }

    public function testStyleTagRulesAreInlinedBeforeExtraCss(): void
    {
        $html = '<html><head><style>.x { font-weight: bold; }</style></head><body><div class="x">Hi</div></body></html>';

        $result = CssInliner::inline($html, ['.x { color: red; }'], ['applyStyleTags' => true]);

        self::assertStringContainsString('style="font-weight: bold; color: red;"', $result);
    }

    public function testRemoveStyleTagsPreservesMediaFontFaceKeyframesAndPseudoRules(): void
    {
        $style = '@media (max-width:600px){.a{color:red}}'
            . ' @font-face { font-family: X; src: url(x.woff); }'
            . ' @keyframes spin { from { transform: rotate(0); } to { transform: rotate(360deg); } }'
            . ' .hover:hover { color: blue; }'
            . ' .plain { color: green; }';
        $html = '<html><head><style>' . $style . '</style></head><body><div class="plain">Hi</div></body></html>';

        $result = CssInliner::inline($html, ['.plain { color: green; }'], ['removeStyleTags' => true]);

        self::assertStringContainsString('@media (max-width:600px){.a{color:red}}', $result);
        self::assertStringContainsString('@font-face { font-family: X; src: url(x.woff); }', $result);
        self::assertStringContainsString('@keyframes spin', $result);
        self::assertStringContainsString('.hover:hover { color: blue; }', $result);
        self::assertStringNotContainsString('.plain { color: green; }', $result);
        self::assertStringContainsString('<div class="plain" style="color: green;">Hi</div>', $result);
    }

    public function testAttributeShortcutsAreAppliedToTableElementsOnly(): void
    {
        $html = '<html><head></head><body><table class="wide"><tr><td class="wide">x</td></tr></table><div class="wide">d</div><img class="wide" /></body></html>';
        $css = '.wide { width: 300px; height: 100px; background-color: #ff0000; background-image: url("https://example.com/bg.png"); text-align: center; vertical-align: middle; }';

        $result = CssInliner::inline($html, [$css]);

        self::assertMatchesRegularExpression('/<table[^>]*width="300"[^>]*height="100"[^>]*bgcolor="#ff0000"[^>]*background="https:\/\/example\.com\/bg\.png"[^>]*align="center"[^>]*valign="middle"/', $result);
        self::assertMatchesRegularExpression('/<td[^>]*width="300"[^>]*height="100"[^>]*bgcolor="#ff0000"/', $result);
        self::assertMatchesRegularExpression('/<img[^>]*width="300"[^>]*height="100"/', $result);
        self::assertMatchesRegularExpression('/<div[^>]*>/', $result);
        self::assertDoesNotMatchRegularExpression('/<div[^>]*\swidth="300"/', $result);
    }

    public function testAttributeShortcutsUseExistingInlineStylesOfMatchedElements(): void
    {
        $html = '<html><head></head><body><table class="styled" style="width:100%;"><tr><td class="styled">x</td></tr></table></body></html>';

        $result = CssInliner::inline($html, ['.styled { color: red; }']);

        self::assertMatchesRegularExpression('/<table[^>]*style="[^"]*width: ?100%[^"]*"[^>]*width="100%"/', $result);
    }

    public function testAttributeShortcutsRespectOptionsAndImportantFlag(): void
    {
        $html = '<html><head></head><body><table class="wide"><tr><td class="wide">x</td></tr></table></body></html>';
        $css = '.wide { width: 300px !important; background-color: #00ff00; }';

        $default = CssInliner::inline($html, [$css]);
        self::assertMatchesRegularExpression('/<table[^>]*width="300"/', $default);
        self::assertStringNotContainsString('width="300px"', $default);
        self::assertStringNotContainsString('!important', $default);

        $disabled = CssInliner::inline($html, [$css], [
            'applyWidthAttributes' => false,
            'applyAttributesTableElements' => false,
        ]);
        self::assertDoesNotMatchRegularExpression('/<table[^>]*\swidth="300"/', $disabled);
        self::assertDoesNotMatchRegularExpression('/<table[^>]*\sbgcolor=/', $disabled);

        $preserved = CssInliner::inline($html, [$css], ['preserveImportant' => true]);
        self::assertMatchesRegularExpression('/<table[^>]*style="[^"]*width: 300px !important[^"]*"[^>]*width="300"/', $preserved);
    }

    public function testPercentDimensionOnlyMapsForTableElementsAndGradientsAreSkipped(): void
    {
        $html = '<html><head></head><body><table class="wide"><tr><td class="wide">x</td></tr></table><img class="wide" /></body></html>';
        $css = '.wide { width: 50%; background-image: linear-gradient(red, blue); }';

        $result = CssInliner::inline($html, [$css]);

        self::assertMatchesRegularExpression('/<table[^>]*width="50%"/', $result);
        self::assertMatchesRegularExpression('/<td[^>]*width="50%"/', $result);
        self::assertDoesNotMatchRegularExpression('/<img[^>]*\swidth=/', $result);
        self::assertStringNotContainsString('background="', $result);
    }

    public function testQuotedSelectorCommasStillMatchForAttributeShortcuts(): void
    {
        $html = '<html><body><table data-key="a,b" style="width:300px;"><tr><td data-key="a,b" style="height:100px;">x</td></tr></table></body></html>';
        $result = CssInliner::inline($html, ['[data-key="a,b"], .unused { color:red; }']);

        self::assertMatchesRegularExpression('/<table[^>]*width="300"/', $result);
        self::assertMatchesRegularExpression('/<td[^>]*height="100"/', $result);
    }

    public function testStyleRemovalPreservesRawRulesUsingOnlyTheFirstSelector(): void
    {
        $kept = '.target:hover, .target { color:blue; }';
        $removed = '.plain, .plain:hover { color:green; }';
        $media = '@media print { .target { content:"}"; /* { } */ } }';
        $html = '<html><head><style>/* leading */ ' . $kept . ' ' . $removed . ' ' . $media . '</style></head><body><div class="target">x</div></body></html>';
        $result = CssInliner::inline($html, [], ['removeStyleTags' => true]);

        self::assertStringContainsString('<style>' . $kept . "\n" . $media . '</style>', $result);
        self::assertStringNotContainsString($removed, $result);
    }

    public function testEarlierAttributeShortcutsSurviveQuotedSemicolonConversion(): void
    {
        $html = '<html><body><table class="target" style="width:300px;background-image:url(\'/a;b.svg\');"><tr><td>x</td></tr></table></body></html>';
        $result = CssInliner::inline($html, ['.target { color:red; }']);

        self::assertMatchesRegularExpression('/<table[^>]*width="300"/', $result);
    }

    public function testRepeatedInlineStylesRemainIndependentAcrossOptions(): void
    {
        $html = '<html><head></head><body><table class="x" style="width:100px;"><tr><td class="x" style="width:100px;">A</td>'
            . '<td class="x" style="width:100px;">B</td></tr></table></body></html>';
        $css = ['.x { color:red !important; }'];
        $normal = CssInliner::inline($html, $css);
        $preserved = CssInliner::inline($html, $css, ['preserveImportant' => true]);
        $disabled = CssInliner::inline($html, $css, ['applyWidthAttributes' => false]);

        self::assertSame(3, substr_count($normal, 'width="100"'));
        self::assertSame(3, substr_count($normal, 'style="width: 100px; color: red;"'));
        self::assertStringNotContainsString('!important', $normal);
        self::assertSame(3, substr_count($preserved, 'color: red !important;'));
        self::assertStringNotContainsString('width="100"', $disabled);
        self::assertSame($normal, CssInliner::inline($html, $css));
    }

    public function testStyleDependentRulesMatchBeforeCascadeMutation(): void
    {
        $html = '<html><body><table class="x"><tr><td>Hi</td></tr></table></body></html>';
        $result = CssInliner::inline($html, ['.x{width:100px}[style*="width"]{height:40px}']);

        self::assertStringContainsString('<table class="x" style="width: 100px;" width="100">', $result);
        self::assertStringNotContainsString('height:', $result);
        self::assertStringNotContainsString('height="', $result);
    }

    public function testImportantRulesOverrideInlineValuesAndOptionsRemainIndependent(): void
    {
        $html = '<html><body><table class="x" style="color:blue;width:50px;"><tr><td>Hi</td></tr></table></body></html>';
        $css = ['.x{color:red!important;height:20px!important}'];
        $normal = CssInliner::inline($html, $css);
        $preserved = CssInliner::inline($html, $css, ['preserveImportant' => true, 'applyHeightAttributes' => false]);

        self::assertStringContainsString('style="width: 50px; color: red; height: 20px;" width="50" height="20"', $normal);
        self::assertStringContainsString('style="width: 50px; color: red!important; height: 20px!important;" width="50"', $preserved);
        self::assertStringNotContainsString('height="20"', $preserved);
        self::assertSame($normal, CssInliner::inline($html, $css));
    }

    public function testStylePropertyOrderMatchesJuiceSpecificitySort(): void
    {
        $html = '<html><head></head><body><td class="x" style="font-size:0px;padding:1px;">x</td></body></html>';

        $normal = CssInliner::inline($html, ['.x { color: red; }']);
        self::assertStringContainsString('style="color: red; font-size: 0px; padding: 1px;"', $normal);

        $important = CssInliner::inline($html, ['.x { color: red !important; }']);
        self::assertStringContainsString('style="font-size: 0px; padding: 1px; color: red;"', $important);
    }

    public function testRestoresEveryConditionalCommentInLargeDocuments(): void
    {
        $rows = '';
        for ($i = 0; $i < 3000; $i++) {
            $rows .= "<!--[if mso]><i>{$i}</i><![endif]--><p class=\"red\">{$i}</p>";
        }

        foreach ([[], ['removeStyleTags' => true]] as $options) {
            $result = CssInliner::inline("<html><body>{$rows}</body></html>", ['.red { color: red; }'], $options);

            self::assertStringNotContainsString('MJMLPHP_', $result);
            preg_match_all('/<!--\[if mso\]><i>(\d+)<\/i><!\[endif\]--><p class="red" style="color: red;">\1<\/p>/', $result, $matches);
            self::assertSame(array_map(strval(...), range(0, 2999)), $matches[1]);
        }
    }
}
