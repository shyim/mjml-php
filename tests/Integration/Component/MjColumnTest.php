<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Tests\Integration\AbstractIntegrationTest;

final class MjColumnTest extends AbstractIntegrationTest
{
    public function testRendersWithCorrectWidthClass(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Single Column</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // Single column = 100% width, so class should be mj-column-per-100
        $nodes = $this->querySelectorAll($html, 'div.mj-column-per-100');
        self::assertGreaterThan(0, $nodes->length, 'Single column should have mj-column-per-100 class');
    }

    public function testMultipleColumnsAutoDistributeWidth(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Column 1</mj-text>
              </mj-column>
              <mj-column>
                <mj-text>Column 2</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // Two columns = 50% each
        $nodes = $this->querySelectorAll($html, 'div.mj-column-per-50');
        self::assertSame(2, $nodes->length, 'Two columns should each have mj-column-per-50 class');
    }

    public function testExplicitWidthIsRespected(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column width="33.33%">
                <mj-text>Narrow Column</mj-text>
              </mj-column>
              <mj-column width="66.67%">
                <mj-text>Wide Column</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        $narrowNodes = $this->querySelectorAll($html, 'div.mj-column-per-33-33');
        self::assertSame(1, $narrowNodes->length, 'Narrow column should have mj-column-per-33-33 class');

        $wideNodes = $this->querySelectorAll($html, 'div.mj-column-per-66-67');
        self::assertSame(1, $wideNodes->length, 'Wide column should have mj-column-per-66-67 class');

        // MJML 5.4.0 rounds Outlook pixel widths (600 * 33.33% = 199.98 → 200)
        self::assertStringContainsString('width:200px;', $html);
        self::assertStringContainsString('width:400px;', $html);
        self::assertStringNotContainsString('width:199.98px;', $html);
        self::assertStringNotContainsString('width:400.02px;', $html);
    }

    public function testVerticalAlignIsApplied(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column vertical-align="middle">
                <mj-text>Middle Aligned</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertSame('middle', $this->extractStyleValue($html, 'div.mj-column-per-100', 'vertical-align'));
    }

    public function testBackgroundColorIsApplied(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column background-color="#cccccc">
                <mj-text>Gray Column</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // background-color is applied to the inner table
        self::assertStringContainsString('background-color:#cccccc;', $html);
    }

    public function testOddGuttersPreserveWidthsPaddingAndMediaQueryOrder(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section padding="0" gutter="5px">'
            . '<mj-column width="200.5px"><mj-text>A</mj-text></mj-column>'
            . '<mj-column width="200.5px"><mj-text>B</mj-text></mj-column>'
            . '<mj-column width="200.5px"><mj-text>C</mj-text></mj-column>'
            . '</mj-section></mj-body></mjml>');

        self::assertSame(2, $this->querySelectorAll($html, 'div.mj-column-px-197')->length);
        self::assertSame(1, $this->querySelectorAll($html, 'div.mj-column-px-196')->length);
        self::assertSame([
            '0% 0% 0.416667% 0%',
            '0.416667% 0% 0.416667% 0%',
            '0.416667% 0% 0% 0%',
        ], $this->collectStyleValues($html, 'div.mj-outlook-group-fix', 'padding'));
        self::assertStringContainsString('width:200px;', $html);
        self::assertMatchesRegularExpression(
            '/\.mj-column-px-197[\s\S]*\.mj-column-gutter-3-1-px-5[\s\S]*\.mj-column-px-196[\s\S]*\.mj-column-gutter-3-3-px-5/',
            $html,
        );
    }

    public function testGroupedRtlGuttersPreserveMobileWidthsAndPadding(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section padding="0" gutter="5px"><mj-group direction="rtl">'
            . '<mj-column width="200.5px"><mj-text>A</mj-text></mj-column>'
            . '<mj-column width="200.5px"><mj-text>B</mj-text></mj-column>'
            . '<mj-column width="200.5px"><mj-text>C</mj-text></mj-column>'
            . '</mj-group></mj-section></mj-body></mjml>');
        $selector = 'div.mj-column-px-197, div.mj-column-px-196';

        self::assertSame(['32.833333%', '32.833333%', '32.666667%'], $this->collectStyleValues($html, $selector, 'width'));
        self::assertSame([
            '0px 0px 0px 3px',
            '0px 2px 0px 3px',
            '0px 2px 0px 0px',
        ], $this->collectStyleValues($html, $selector, 'padding'));
        self::assertStringContainsString('mj-column-gutter-3-1-px-5-rtl', $html);
    }

    public function testRawSiblingsKeepTheirPositionsInGutterClassNames(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section padding="0" gutter="5px">'
            . '<mj-raw><!-- before --></mj-raw>'
            . '<mj-column width="200.5px"><mj-text>A</mj-text></mj-column>'
            . '<mj-raw><!-- between A and B --></mj-raw>'
            . '<mj-column width="200.5px"><mj-text>B</mj-text></mj-column>'
            . '<mj-raw><!-- between B and C --></mj-raw>'
            . '<mj-column width="200.5px"><mj-text>C</mj-text></mj-column>'
            . '<mj-raw><!-- after --></mj-raw>'
            . '</mj-section></mj-body></mjml>');

        self::assertSame(2, $this->querySelectorAll($html, 'div.mj-column-px-196')->length);
        self::assertSame(1, $this->querySelectorAll($html, 'div.mj-column-px-195')->length);
        foreach ([2, 4, 6] as $position) {
            self::assertSame(1, $this->querySelectorAll($html, 'div.mj-column-gutter-7-' . $position . '-px-5')->length);
        }
        self::assertSame([
            '0.416667% 0% 0.416667% 0%',
            '0.416667% 0% 0.416667% 0%',
            '0.416667% 0% 0.416667% 0%',
        ], $this->collectStyleValues($html, 'div.mj-outlook-group-fix', 'padding'));
    }

    public function testThreeAutoColumnsUseJavaScriptNumberPrecision(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section>'
            . '<mj-column><mj-text>A</mj-text></mj-column>'
            . '<mj-column><mj-text>B</mj-text></mj-column>'
            . '<mj-column><mj-text>C</mj-text></mj-column>'
            . '</mj-section></mj-body></mjml>');

        self::assertStringContainsString('mj-column-per-33-333333333333336', $html);
        self::assertStringContainsString('width:33.333333333333336% !important; max-width: 33.333333333333336%;', $html);
        self::assertStringNotContainsString('mj-column-per-33-333333 ', $html);
    }
}
