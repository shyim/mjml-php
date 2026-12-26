<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\CssRuleMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\CssSelector\CssSelectorConverter;

final class CssRuleMatcherTest extends TestCase
{
    public function testMatchesKeepSelectorOrderAndDeduplicateElements(): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><head><title class="target">Title</title></head><body><div id="first" class="target" data-key="a,b">A</div><div id="last" class="target">B</div></body></html>');
        $elements = CssRuleMatcher::find($document, '#last, [data-key="a,b"] {color:red} .target {width:20px}');

        self::assertSame(['last', 'first'], array_map(static fn(\DOMElement $element): string => $element->getAttribute('id'), $elements));
    }

    #[DataProvider('selectors')]
    public function testIndexedAndFallbackSelectorsMatchSymfonyExactly(string $selector): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html class="x"><head><title class="x">Title</title></head><body>'
            . '<div id="outer" class="x x"><span id="first">A</span><div id="nested" class="x y"><span id="second" class="x">B</span></div><span id="third">C</span></div>'
            . '<div id="later" class="x&#9;y&#10;z&#13;x"><span id="fourth">D</span></div>'
            . '<div id="upper" class="X foo:bar -x"><span id="fifth" data-key="a,b">E</span></div>'
            . '<div id="nonbreaking" class="x&nbsp;y"><span>F</span></div></body></html>');
        $expression = (new CssSelectorConverter())->toXPath($selector);
        $expected = (new \DOMXPath($document))->query($expression);
        self::assertNotFalse($expected);

        self::assertSame(iterator_to_array($expected), (new CssRuleMatcher($document))->match($selector));
    }

    /** @return iterable<string, array{string}> */
    public static function selectors(): iterable
    {
        foreach (['.x', '.x span', '.x SPAN', ".x\tspan", '.y', '.y span', '.X', '.X span', '.missing', '.missing span', '.x div', '.x > span', '.x + div', '#nested span', '[data-key="a,b"]', '.x:not(.y)', '.x:nth-child(2)', '.foo\\:bar', '.-x', '.x, .X'] as $selector) {
            yield $selector => [$selector];
        }
    }

    public function testGeneralMatchingIncludesNonvisualNodesButCompatibilityDoesNot(): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><head><title class="x">Title</title></head><body><div class="x">Hi</div></body></html>');

        self::assertCount(2, (new CssRuleMatcher($document))->match('.x'));
        self::assertCount(1, CssRuleMatcher::find($document, '.x{color:red}'));
    }

    public function testIndexedTagLookupKeepsUnprefixedXPathNamespaceSemantics(): void
    {
        $document = new \DOMDocument();
        $document->loadXML('<root class="x"><span xmlns="urn:example">A</span><span id="plain">B</span></root>');
        $elements = (new CssRuleMatcher($document))->match('.x span');

        self::assertCount(1, $elements);
        self::assertSame('plain', $elements[0]->getAttribute('id'));
    }

    public function testMatchingIsIsolatedBetweenDocuments(): void
    {
        $first = new \DOMDocument();
        $first->loadHTML('<html><body><div class="x">Hi</div></body></html>');
        $second = new \DOMDocument();
        $second->loadHTML('<html><body><div class="y">Hi</div></body></html>');

        self::assertCount(1, (new CssRuleMatcher($first))->match('.x'));
        self::assertSame([], (new CssRuleMatcher($second))->match('.x'));
    }

    public function testIgnoredPseudosInvalidSelectorsAndAtRulesDoNotMatch(): void
    {
        $document = new \DOMDocument();
        $document->loadHTML('<html><body><div class="target">A</div></body></html>');

        self::assertSame([], CssRuleMatcher::find($document, '.target:hover {color:red} .target::before {content:"x"} ??? {color:blue} @media print {.target {color:green}}'));
        self::assertCount(1, CssRuleMatcher::find($document, '.target:hover, .target {color:red}'));
    }
}
