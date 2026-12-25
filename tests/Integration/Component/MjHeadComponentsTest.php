<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Tests\Integration\AbstractIntegrationTest;

class MjHeadComponentsTest extends AbstractIntegrationTest
{
    public function testMjTitleSetsTheTitleTag(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-title>My Email Title</mj-title></mj-head><mj-body><mj-section><mj-column><mj-text>Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('<title>My Email Title</title>', $html);
    }

    public function testMjPreviewSetsThePreviewDiv(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-preview>Preview text here</mj-preview></mj-head><mj-body><mj-section><mj-column><mj-text>Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('Preview text here', $html);
        // Preview should be in a hidden div
        self::assertStringContainsString('display:none', $html);
    }

    public function testMjPreviewPreservesHtmlEntities(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-preview>Preview &lt;text&gt; &amp; more</mj-preview></mj-head><mj-body><mj-section><mj-column><mj-text>Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('>Preview &lt;text&gt; &amp; more</div>', $html);
        self::assertStringNotContainsString('&amp;lt;', $html);
        self::assertStringNotContainsString('&amp;amp;', $html);
    }

    public function testMjFontAddsFontImportTags(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-font name="Roboto" href="https://fonts.googleapis.com/css?family=Roboto" /></mj-head><mj-body><mj-section><mj-column><mj-text font-family="Roboto">Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        // Font should be imported via a link or style tag
        self::assertStringContainsString('https://fonts.googleapis.com/css?family=Roboto', $html);
    }

    public function testMjFontWithQueryAmpersandKeepsTheBody(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-font name="Open Sans" href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400&display=swap" /></mj-head><mj-body><mj-section><mj-column><mj-text font-family="Open Sans">Please confirm</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('Please confirm', $html);
        self::assertStringContainsString('family=Open+Sans:wght@400&display=swap', $html);
        self::assertDoesNotMatchRegularExpression('/<body[^>]*>\s*<\/body>/', $html);
    }

    public function testMjStyleAddsCustomCss(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-style>.custom-class { color: red; }</mj-style></mj-head><mj-body><mj-section><mj-column><mj-text>Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('.custom-class { color: red; }', $html);
    }

    public function testMjRawInsideHeadIsEmittedInsideHead(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-raw><meta name="color-scheme" content="light dark"></mj-raw></mj-head><mj-body><mj-section><mj-column><mj-text>Hello</mj-text></mj-column></mj-section></mj-body></mjml>');

        $headStart = strpos($html, '<head>');
        $headEnd = strpos($html, '</head>');
        $rawPos = strpos($html, '<meta name="color-scheme" content="light dark">');
        $bodyPos = strpos($html, '<body');

        self::assertNotFalse($headStart);
        self::assertNotFalse($headEnd);
        self::assertNotFalse($rawPos, 'mj-raw content should be emitted');
        self::assertGreaterThan($headStart, $rawPos, 'mj-raw content should be after <head>');
        self::assertLessThan($headEnd, $rawPos, 'mj-raw content should be before </head>');
        self::assertNotFalse($bodyPos);
        self::assertLessThan($bodyPos, $rawPos, 'mj-raw content should not be inside the body');
    }

    public function testMultipleMjRawElementsInsideHeadPreserveOrder(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-raw><meta name="first" content="1"></mj-raw><mj-raw><link rel="stylesheet" href="custom.css"></mj-raw></mj-head><mj-body><mj-section><mj-column><mj-text>Hello</mj-text></mj-column></mj-section></mj-body></mjml>');

        $firstPos = strpos($html, '<meta name="first" content="1">');
        $secondPos = strpos($html, '<link rel="stylesheet" href="custom.css">');

        self::assertNotFalse($firstPos);
        self::assertNotFalse($secondPos);
        self::assertLessThan($secondPos, $firstPos, 'mj-raw elements should keep their document order');
    }

    public function testMjBreakpointChangesTheMediaQueryBreakpoint(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-breakpoint width="400px" /></mj-head><mj-body><mj-section><mj-column><mj-text>Content</mj-text></mj-column></mj-section></mj-body></mjml>');

        // The media query should use 400px as the breakpoint
        self::assertStringContainsString('400px', $html);
        // Default is 480px, so 480 should NOT appear as a breakpoint
        self::assertStringNotContainsString('max-width:480px', $html);
    }

    public function testMjAttributesSetsDefaultAttributesOnComponents(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-attributes><mj-text color="#ff0000" font-size="20px" /></mj-attributes></mj-head><mj-body><mj-section><mj-column><mj-text>Styled via attributes</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('Styled via attributes', $html);
        // The text should have the default color and font-size applied
        self::assertStringContainsString('color:#ff0000', $html);
        self::assertStringContainsString('font-size:20px', $html);
    }
}
