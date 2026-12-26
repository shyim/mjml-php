<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Component\Body\MjSection;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Tests\Integration\AbstractIntegrationTest;
use MjmlPHP\Validation\ValidationLevel;
use PHPUnit\Framework\Attributes\DataProvider;

final class MjSectionTest extends AbstractIntegrationTest
{
    /** @return iterable<string, array{string, bool, bool}> */
    public static function backgroundModes(): iterable
    {
        foreach (['mj-section', 'mj-wrapper'] as $tag) {
            yield $tag . ' default' => [$tag, false, false];
            yield $tag . ' minify' => [$tag, true, false];
            yield $tag . ' beautify' => [$tag, false, true];
        }
    }

    #[DataProvider('backgroundModes')]
    public function testSectionAndWrapperPreserveCssAndVmlPositions(string $tag, bool $minify, bool $beautify): void
    {
        $content = '<mj-column><mj-text>Position</mj-text></mj-column>';
        if ($tag === 'mj-wrapper') {
            $content = '<mj-section>' . $content . '</mj-section>';
        }
        $html = Mjml::render(
            '<mjml><mj-body><' . $tag . ' background-url="/bg.png" background-size="cover" background-repeat="no-repeat"'
            . ' background-position="bottom left" background-position-x="25%" background-position-y="75%" full-width="full-width">'
            . $content . '</' . $tag . '></mj-body></mjml>',
            new MjmlOptions(minify: $minify, beautify: $beautify),
        )->html;

        self::assertStringContainsString('origin="-0.25, 0.25"', $html);
        self::assertStringContainsString('position="-0.25, 0.25"', $html);
        self::assertStringContainsString('size="1,1" aspect="atleast"', $html);
        self::assertStringContainsString('mso-width-percent:1000', $html);
        self::assertMatchesRegularExpression('/background-position:\\s*25% 75%/', $html);
    }

    public function testBackgroundCalculationRetainsProtectedSubclassOverrides(): void
    {
        $html = Mjml::render(
            '<mjml><mj-body><mj-positioned-section background-url="/bg.png" background-size="contain" background-repeat="no-repeat">'
            . '<mj-column><mj-text>Custom position</mj-text></mj-column></mj-positioned-section></mj-body></mjml>',
            new MjmlOptions(validationLevel: ValidationLevel::Skip),
            [MjPositionedSection::class],
        )->html;

        self::assertStringContainsString('background-position:25% 75%', $html);
        self::assertStringContainsString('origin="-0.25, 0.25"', $html);
        self::assertStringContainsString('aspect="atmost"', $html);
    }

    public function testBasicSectionRendersWithTableStructure(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-text>Content</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // Section renders a div wrapping a table
        $nodes = $this->querySelectorAll($html, 'div > table > tbody > tr > td');
        self::assertGreaterThan(0, $nodes->length, 'Section should render with table structure');
    }

    public function testBackgroundColorIsApplied(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section background-color="#ff0000">
              <mj-column>
                <mj-text>Red Section</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertStringContainsString('background:#ff0000;', $html);
        self::assertStringContainsString('background-color:#ff0000;', $html);
    }

    public function testPaddingIsAppliedToTd(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section padding="30px 40px">
              <mj-column>
                <mj-text>Padded Section</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertStringContainsString('padding:30px 40px;', $html);
    }

    public function testFullWidthModeChangesStructure(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section full-width="full-width" background-color="#0000ff">
              <mj-column>
                <mj-text>Full Width</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // In full-width mode, the background-color is applied to the outer table (tableFullwidth style),
        // and the section is wrapped in an outer table
        $nodes = $this->querySelectorAll($html, 'table > tbody > tr > td > div');
        self::assertGreaterThan(0, $nodes->length, 'Full-width should wrap section in outer table');

        // The outer table should have the background
        self::assertSame('100%', $this->extractStyleValue($html, 'table', 'width'));
    }

    public function testBackgroundUrlGeneratesVmlForOutlook(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section background-url="https://example.com/bg.jpg" background-color="#ffffff">
              <mj-column>
                <mj-text>BG Section</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // VML v:rect and v:fill should be present for Outlook background support
        self::assertStringContainsString('v:rect', $html);
        self::assertStringContainsString('v:fill', $html);
        self::assertStringContainsString('https://example.com/bg.jpg', $html);
    }

    public function testCssClassIsAppliedToDiv(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section css-class="my-section">
              <mj-column>
                <mj-text>Classed Section</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        $nodes = $this->querySelectorAll($html, 'div.my-section');
        self::assertGreaterThan(0, $nodes->length, 'css-class "my-section" should be applied to the div');
    }

    public function testGutterReducesDesktopColumnWidthAndAddsSidePadding(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section gutter="20px"><mj-column><mj-text>A</mj-text></mj-column><mj-column><mj-text>B</mj-text></mj-column></mj-section></mj-body></mjml>');

        $nodes = $this->querySelectorAll($html, 'div.mj-column-per-48-333333');
        self::assertSame(2, $nodes->length);

        self::assertStringContainsString('mj-column-gutter-2-1-per-3-333333', $html);
        self::assertStringContainsString('mj-column-gutter-2-2-per-3-333333', $html);
        self::assertStringContainsString('padding: 0% 1.666667% 0% 0% !important;', $html);
        self::assertStringContainsString('padding: 0% 0% 0% 1.666667% !important;', $html);
        self::assertStringContainsString('width:300px;padding:0px 10px 0px 0px;', $html);
        self::assertStringContainsString('width:300px;padding:0px 0px 0px 10px;', $html);
    }

    public function testRtlGutterReversesHorizontalPadding(): void
    {
        $html = $this->renderMjml('<mjml><mj-body><mj-section gutter="20px" direction="rtl"><mj-column><mj-text>A</mj-text></mj-column><mj-column><mj-text>B</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertStringContainsString('mj-column-gutter-2-1-per-3-333333-rtl', $html);
        self::assertStringContainsString('padding: 0% 0% 0% 1.666667% !important;', $html);
        self::assertStringContainsString('width:300px;padding:0px 0px 0px 10px;', $html);
    }

    public function testPercentGutterAndGroupInlineDesktopPadding(): void
    {
        $percent = $this->renderMjml('<mjml><mj-body><mj-section gutter="5%"><mj-column><mj-text>A</mj-text></mj-column><mj-column><mj-text>B</mj-text></mj-column></mj-section></mj-body></mjml>');
        self::assertStringContainsString('mj-column-per-47-5', $percent);
        self::assertStringContainsString('mj-column-gutter-2-1-per-5', $percent);
        self::assertStringContainsString('width:300px;padding:0px 15px 0px 0px;', $percent);

        $group = $this->renderMjml('<mjml><mj-body><mj-section gutter="20px"><mj-group><mj-column><mj-text>A</mj-text></mj-column><mj-column><mj-text>B</mj-text></mj-column></mj-group></mj-section></mj-body></mjml>');
        self::assertStringContainsString('width:48.333333%;padding:0% 1.666667% 0% 0%;', $group);
        self::assertStringNotContainsString('mj-column-gutter-2-1-per-3-333333 {', $group);
    }

    public function testGutterIsAllowedUnderStrictValidation(): void
    {
        $result = Mjml::render('<mjml><mj-body><mj-section gutter="20px"><mj-column><mj-text>A</mj-text></mj-column><mj-column><mj-text>B</mj-text></mj-column></mj-section></mj-body></mjml>');

        self::assertSame([], $result->errors);
        self::assertStringContainsString('mj-column-gutter-2-1-per-3-333333', $result->html);
    }
}

final class MjPositionedSection extends MjSection
{
    public static function getComponentName(): string
    {
        return 'mj-positioned-section';
    }

    protected function getBackgroundPosition(): array
    {
        return ['posX' => '25%', 'posY' => '75%'];
    }
}
