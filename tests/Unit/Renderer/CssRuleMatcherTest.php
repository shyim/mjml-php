<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\CssRuleMatcher;
use PHPUnit\Framework\TestCase;

final class CssRuleMatcherTest extends TestCase
{
    public function testMatchesKeepSelectorOrderAndDeduplicateElements(): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><head><title class="target">Title</title></head><body><div id="first" class="target" data-key="a,b">A</div><div id="last" class="target">B</div></body></html>');
        $elements = CssRuleMatcher::find($document, '#last, [data-key="a,b"] {color:red} .target {width:20px}');

        self::assertSame(['last', 'first'], array_map(static fn(\DOMElement $element): string => $element->getAttribute('id'), $elements));
    }

    public function testIgnoredPseudosInvalidSelectorsAndAtRulesDoNotMatch(): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><body><div class="target">A</div></body></html>');

        self::assertSame([], CssRuleMatcher::find($document, '.target:hover {color:red} .target::before {content:"x"} ??? {color:blue} @media print {.target {color:green}}'));
        self::assertCount(1, CssRuleMatcher::find($document, '.target:hover, .target {color:red}'));
    }
}
