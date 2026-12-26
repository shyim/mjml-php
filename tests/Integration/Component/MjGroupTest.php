<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Tests\Integration\AbstractIntegrationTest;
use PHPUnit\Framework\Attributes\DataProvider;

class MjGroupTest extends AbstractIntegrationTest
{
    /** @return iterable<string, array{bool, bool}> */
    public static function outputModes(): iterable
    {
        yield 'default' => [false, false];
        yield 'minify' => [true, false];
        yield 'beautify' => [false, true];
    }

    #[DataProvider('outputModes')]
    public function testFractionalGroupWidthsKeepDistinctClassAndChildWidths(bool $minify, bool $beautify): void
    {
        $html = Mjml::render(
            '<mjml><mj-body><mj-section><mj-group width="200.5px" direction="rtl">'
            . '<mj-column width="100.5px"><mj-text>Fractional</mj-text></mj-column>'
            . '<mj-raw><i>Raw sibling</i></mj-raw></mj-group></mj-section></mj-body></mjml>',
            new MjmlOptions(minify: $minify, beautify: $beautify),
        )->html;

        self::assertStringContainsString('mj-column-px-200-5 mj-outlook-group-fix', $html);
        self::assertMatchesRegularExpression('/direction:\\s*rtl/', $html);
        self::assertMatchesRegularExpression('/width:\\s*50.25%/', $html);
        self::assertStringContainsString('Raw sibling', $html);
    }

    public function testGroupWithMultipleColumnsDistributesWidth(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section><mj-group><mj-column><mj-text>Col 1</mj-text></mj-column><mj-column><mj-text>Col 2</mj-text></mj-column></mj-group></mj-section></mj-body></mjml>');

        self::assertStringContainsString('Col 1', $html);
        self::assertStringContainsString('Col 2', $html);

        // Group renders with mj-outlook-group-fix class
        $nodes = $this->querySelectorAll($html, 'div.mj-outlook-group-fix');
        self::assertGreaterThan(0, $nodes->length, 'Expected div with mj-outlook-group-fix class');
    }

    public function testOutlookConditionalTableStructureIsPresent(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section><mj-group><mj-column><mj-text>Outlook Group</mj-text></mj-column></mj-group></mj-section></mj-body></mjml>');

        // Group should have Outlook conditional comments wrapping table/tr/td structure
        self::assertStringContainsString('<!--[if mso | IE]>', $html);
        self::assertStringContainsString('<![endif]-->', $html);
    }

    public function testDirectionAttributeIsApplied(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section><mj-group direction="rtl"><mj-column><mj-text>RTL</mj-text></mj-column></mj-group></mj-section></mj-body></mjml>');

        // The group div should have direction:rtl in its style
        $direction = $this->extractStyleValue($html, 'div.mj-outlook-group-fix', 'direction');
        self::assertSame('rtl', $direction);
    }

    public function testGroupColumnsUseIntegerMobileWidthFallback(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section><mj-group>'
            . '<mj-column><mj-text>A</mj-text></mj-column>'
            . '<mj-column><mj-text>B</mj-text></mj-column>'
            . '<mj-column><mj-text>C</mj-text></mj-column>'
            . '</mj-group></mj-section></mj-body></mjml>');

        self::assertStringContainsString('mj-column-per-33-333333333333336', $html);
        self::assertStringContainsString('display:inline-block;vertical-align:top;width:33%', $html);
        self::assertStringNotContainsString('width:33.33%', $html);
    }

    public function testGroupColumnsUsePreciseMobileWidthForPixelColumns(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section><mj-group>'
            . '<mj-column width="100.5px"><mj-text>Half</mj-text></mj-column>'
            . '</mj-group></mj-section></mj-body></mjml>');

        self::assertStringContainsString('display:inline-block;vertical-align:top;width:16.75%', $html);
    }
}
