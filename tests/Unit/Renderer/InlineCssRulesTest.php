<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\InlineCssRules;
use PHPUnit\Framework\TestCase;

final class InlineCssRulesTest extends TestCase
{
    public function testRulesAreStablySortedBySpecificityAndSourceOrder(): void
    {
        $rules = InlineCssRules::compile('#x{color:red}.x,.y{padding:1px}div{color:blue}.x{width:20px}');

        self::assertSame(['div', '.x', '.y', '.x', '#x'], array_column($rules, 'selector'));
        self::assertSame([[0, 0, 1], [0, 1, 0], [0, 1, 0], [0, 1, 0], [1, 0, 0]], array_column($rules, 'specificity'));
        self::assertSame([2, 1, 1, 3, 0], array_column($rules, 'order'));
    }

    public function testSpecificityPreservesAttributeAndPseudoCounting(): void
    {
        $rules = InlineCssRules::compile('div.x[data-id="#a"]:not(.y):first-child::before{color:red}');

        self::assertSame([1, 4, 2], $rules[0]['specificity']);
    }

    public function testCharsetMediaAndWhitespaceCleanupPreserveQuotedValueBehavior(): void
    {
        $rules = InlineCssRules::compile('@charset "UTF-8"; @media print{.x{color:red}}' . "\n.x/*note*/{content:\"a\nb\";padding:\t1px  2px}");

        self::assertCount(1, $rules);
        self::assertSame('.x', $rules[0]['selector']);
        self::assertSame([['content', "'ab'", false], ['padding', '1px 2px', false]], $rules[0]['declarations']);
    }

    public function testMalformedAndQuotedRuleDelimitersKeepTheEstablishedSplit(): void
    {
        $rules = InlineCssRules::compile('[data-key="a,b"]{color:red}.x{content:"a;{b}";width:20px}.last{color:blue');

        self::assertSame(["b']", "[data-key='a", '.x', '.last'], array_column($rules, 'selector'));
        self::assertSame([['content', "'a", false]], $rules[2]['declarations']);
        self::assertSame([['color', 'blue', false]], $rules[3]['declarations']);
    }

    public function testDeclarationsKeepDuplicateNamesEmptyNamesAndImportantSubstring(): void
    {
        self::assertSame([
            ['color', 'red', false],
            ['Color', 'blue', false],
            ['color', 'green !IMPORTANT', true],
            ['', 'value', false],
            ['content', "'!important text'", true],
        ], InlineCssRules::parseDeclarations('color:red;Color:blue;color:green !IMPORTANT;:value;empty:;broken;content:"!important text";'));
    }

    public function testBase64SegmentsAreRejoinedButOtherQuotedSemicolonsAreNot(): void
    {
        self::assertSame([
            ['background', 'url(data:image/png;base64,AA==)', false],
            ['content', "'a", false],
            ['width', '20px', false],
        ], InlineCssRules::parseDeclarations('background:url(data:image/png;base64,AA==);content:"a;b";width:20px;'));
    }

    public function testEmptyAndInvalidRulesHaveNoDeclarations(): void
    {
        self::assertSame([], InlineCssRules::compile(''));
        self::assertSame([], InlineCssRules::compile('broken'));
        self::assertSame([], InlineCssRules::parseDeclarations('broken;empty:;'));
        self::assertSame([], InlineCssRules::compile('.x{}')[0]['declarations']);
    }
}
