<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\InlineCssRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InlineCssRulesTest extends TestCase
{
    public function testEachSelectorGetsARuleInSourceOrder(): void
    {
        $rules = InlineCssRules::compile('#x{color:red}.x,.y{padding:1px}div{color:blue}[data-key="a,b"]{width:20px}');

        self::assertSame(['#x', '.x', '.y', 'div', '[data-key="a,b"]'], array_column($rules, 'selector'));
        self::assertSame([0, 1, 1, 2, 3], array_column($rules, 'order'));
    }

    /** @param array{int, int, int} $expected */
    #[DataProvider('specificities')]
    public function testSpecificity(string $selector, array $expected): void
    {
        self::assertSame($expected, InlineCssRules::compile($selector . '{color:red}')[0]['specificity']);
    }

    /** @return iterable<string, array{string, array{int, int, int}}> */
    public static function specificities(): iterable
    {
        yield 'everything' => ['div.x[data-id="#a"]:not(.y):first-child::before', [0, 3, 3]];
        yield 'id and descendants' => ['#a > ul li', [1, 0, 2]];
        yield 'universal' => ['*', [0, 0, 0]];
    }

    public function testAtRulesAndCommentsAreSkipped(): void
    {
        $rules = InlineCssRules::compile('@charset "UTF-8"; @import url(a.css); @media print{.x{color:red}}' . "\n.x/*note*/{/* ; */padding:\t1px\n 2px}");

        self::assertCount(1, $rules);
        self::assertSame('.x', $rules[0]['selector']);
        self::assertSame([['padding', '1px 2px', false]], $rules[0]['declarations']);
    }

    public function testDelimitersInQuotesAndUrlsDoNotEndADeclaration(): void
    {
        $rules = InlineCssRules::compile('.x{content:"a;{b}";background:url(data:image/png;base64,AA==);width:20px}');

        self::assertSame([
            ['content', '"a;{b}"', false],
            ['background', 'url(data:image/png;base64,AA==)', false],
            ['width', '20px', false],
        ], $rules[0]['declarations']);
    }

    public function testLastRuleMayLackItsClosingBrace(): void
    {
        self::assertSame([['color', 'blue', false]], InlineCssRules::compile('.last{color:blue')[0]['declarations']);
    }

    public function testDeclarationsKeepDuplicateNamesAndSkipIncompleteOnes(): void
    {
        self::assertSame([
            ['color', 'red', false],
            ['Color', 'blue', false],
            ['color', 'green !IMPORTANT', true],
            ['content', '"!important text"', false],
        ], InlineCssRules::parseDeclarations('color:red;Color:blue;color:green !IMPORTANT;:value;empty:;broken;content:"!important text";'));
    }

    public function testRulesWithoutDeclarationsAreSkipped(): void
    {
        self::assertSame([], InlineCssRules::compile(''));
        self::assertSame([], InlineCssRules::compile('broken'));
        self::assertSame([], InlineCssRules::compile('.x{}'));
    }
}
