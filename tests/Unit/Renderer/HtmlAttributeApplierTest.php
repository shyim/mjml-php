<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\HtmlAttributeApplier;
use PHPUnit\Framework\TestCase;

final class HtmlAttributeApplierTest extends TestCase
{
    public function testSelectorListsAndChildCombinator(): void
    {
        $html = '<div class="box"><div>A</div></div>'
            . '<div class="other"><section><div>B</div></section></div>'
            . '<div class="unrelated"><div>C</div></div>';

        $result = HtmlAttributeApplier::apply($html, [
            '.box > div, .other div' => ['data-x' => '1'],
        ]);

        self::assertSame(
            '<div class="box"><div data-x="1">A</div></div>'
            . '<div class="other"><section><div data-x="1">B</div></section></div>'
            . '<div class="unrelated"><div>C</div></div>',
            trim($result),
        );
    }

    public function testSiblingCombinators(): void
    {
        $html = '<div><h1>Title</h1><p>First</p><p>Second</p></div>';

        $result = HtmlAttributeApplier::apply($html, [
            'h1 + p' => ['data-adjacent' => 'yes'],
            'h1 ~ p' => ['data-sibling' => 'yes'],
        ]);

        self::assertStringContainsString('<p data-adjacent="yes" data-sibling="yes">First</p>', $result);
        self::assertStringContainsString('<p data-sibling="yes">Second</p>', $result);
    }

    public function testPseudoClasses(): void
    {
        $html = '<ul><li class="skip">One</li><li>Two</li><li>Three</li></ul>';

        $result = HtmlAttributeApplier::apply($html, [
            'li:not(.skip)' => ['data-item' => 'yes'],
            'li:last-child' => ['data-last' => 'yes'],
        ]);

        self::assertStringContainsString('<li class="skip">One</li>', $result);
        self::assertStringContainsString('<li data-item="yes">Two</li>', $result);
        self::assertStringContainsString('<li data-item="yes" data-last="yes">Three</li>', $result);
    }

    public function testAttributeAndIdSelectors(): void
    {
        $html = '<div id="main"><a href="https://example.com" data-role="cta">Go</a><a href="https://example.com">Other</a></div>';

        $result = HtmlAttributeApplier::apply($html, [
            '#main a[data-role="cta"]' => ['data-track' => 'cta'],
        ]);

        self::assertStringContainsString('<a href="https://example.com" data-role="cta" data-track="cta">Go</a>', $result);
        self::assertStringContainsString('<a href="https://example.com">Other</a>', $result);
    }

    public function testMultipleTopLevelElementsAreMatched(): void
    {
        $html = '<div class="first"><span>A</span></div><div class="second"><span>B</span></div>';

        $result = HtmlAttributeApplier::apply($html, [
            '.first span, .second span' => ['data-x' => '1'],
        ]);

        self::assertSame(
            '<div class="first"><span data-x="1">A</span></div><div class="second"><span data-x="1">B</span></div>',
            trim($result),
        );
    }

    public function testUnsupportedOrInvalidSelectorsAreSkipped(): void
    {
        $html = '<div class="box"><p>A</p></div>';

        $result = HtmlAttributeApplier::apply($html, [
            'p:hover' => ['data-hover' => 'yes'],
            'div[' => ['data-invalid' => 'yes'],
            '.box p' => ['data-x' => '1'],
        ]);

        self::assertSame('<div class="box"><p data-x="1">A</p></div>', trim($result));
    }

    public function testAttributeValueWithBothQuoteTypes(): void
    {
        $html = '<div><span data-label="it\'s &quot;quoted&quot;">A</span></div>';

        $result = HtmlAttributeApplier::apply($html, [
            "span[data-label=\"it's \\\"quoted\\\"\"]" => ['data-x' => '1'],
        ]);

        self::assertStringContainsString('data-x="1"', $result);
    }
}
