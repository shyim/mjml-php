<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

final class MjAttributesTest extends AbstractIntegrationTest
{
    public function testMjAttributesBodyBackgroundColorIsAppliedToBody(): void
    {
        $mjml = '
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-body background-color="#f4f4f4" />
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-section><mj-column><mj-text>Hi</mj-text></mj-column></mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertSame('#f4f4f4', $this->extractStyleValue($html, 'body', 'background-color'));
    }

    public function testMjClassBodyBackgroundColorIsAppliedToBody(): void
    {
        $mjml = '
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-class name="bodybg" background-color="#123456" />
            </mj-attributes>
          </mj-head>
          <mj-body mj-class="bodybg">
            <mj-section><mj-column><mj-text>Hi</mj-text></mj-column></mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertSame('#123456', $this->extractStyleValue($html, 'body', 'background-color'));
    }

    public function testNestedMjClassDescendantDefaultsAreInheritedThroughRenderTree(): void
    {
        $mjml = '
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-class name="dark" background-color="#000000">
                <mj-text color="#00ff00" font-size="18px" />
              </mj-class>
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-section mj-class="dark">
              <mj-column>
                <mj-text css-class="nested">Nested text</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        // Direct mj-class attribute on the section
        self::assertStringContainsString('background-color:#000000', $html);
        // Nested defaults inherited by the descendant mj-text
        self::assertSame('#00ff00', $this->extractStyleValue($html, 'td.nested > div', 'color'));
        self::assertSame('18px', $this->extractStyleValue($html, 'td.nested > div', 'font-size'));
    }

    public function testNestedMjClassDescendantDefaultsPropagateThroughWrapperSectionAndColumn(): void
    {
        $mjml = '
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-class name="theme">
                <mj-text align="center" />
              </mj-class>
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-wrapper mj-class="theme">
              <mj-section>
                <mj-column>
                  <mj-text css-class="deep">Deep text</mj-text>
                </mj-column>
              </mj-section>
            </mj-wrapper>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertSame('center', $this->extractStyleValue($html, 'td.deep > div', 'text-align'));
    }

    public function testExplicitAttributeOverridesInheritedMjClassDefault(): void
    {
        $mjml = '
        <mjml>
          <mj-head>
            <mj-attributes>
              <mj-class name="dark">
                <mj-text color="#00ff00" />
              </mj-class>
            </mj-attributes>
          </mj-head>
          <mj-body>
            <mj-section mj-class="dark">
              <mj-column>
                <mj-text css-class="nested" color="#ff0000">Explicit text</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertSame('#ff0000', $this->extractStyleValue($html, 'td.nested > div', 'color'));
    }

    #[DataProvider('childDefaults')]
    public function testChildDefaultsOverrideValuesPassedDownByTheParent(string $head, string $sectionAttributes, string $childAttributes): void
    {
        $html = $this->renderMjml("<mjml><mj-head><mj-attributes>{$head}</mj-attributes></mj-head>"
            . "<mj-body><mj-section {$sectionAttributes}><mj-column><mj-social color=\"blue\" font-size=\"11px\">"
            . "<mj-social-element css-class=\"el\" name=\"web\" href=\"h\" {$childAttributes}>W</mj-social-element>"
            . '</mj-social></mj-column></mj-section></mj-body></mjml>');

        self::assertSame('red', $this->extractStyleValue($html, 'tr.el td > a[style]', 'color'));
        self::assertSame('11px', $this->extractStyleValue($html, 'tr.el td > a[style]', 'font-size'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function childDefaults(): iterable
    {
        yield 'mj-attributes' => ['<mj-social-element color="red" />', '', ''];
        yield 'mj-class' => ['<mj-class name="c" color="red" />', '', 'mj-class="c"'];
        yield 'nested mj-class' => ['<mj-class name="c"><mj-social-element color="red" /></mj-class>', 'mj-class="c"', ''];
        yield 'own attribute' => ['<mj-social-element color="green" />', '', 'color="red"'];
    }

    public function testParentValuesOverrideMjAllOnChildren(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-attributes><mj-all color="green" /></mj-attributes></mj-head>'
            . '<mj-body><mj-section><mj-column><mj-social color="blue"><mj-social-element css-class="el" name="web" href="h">W</mj-social-element>'
            . '</mj-social></mj-column></mj-section></mj-body></mjml>');

        self::assertSame('blue', $this->extractStyleValue($html, 'tr.el td > a[style]', 'color'));
    }

    public function testAccordionAndCarouselChildrenUseTheirOwnDefaults(): void
    {
        $html = $this->renderMjml('<mjml><mj-head><mj-attributes>'
            . '<mj-accordion-element border="7px solid pink" /><mj-carousel-image border-radius="1px" tb-width="40px" />'
            . '</mj-attributes></mj-head><mj-body><mj-section><mj-column>'
            . '<mj-accordion><mj-accordion-element><mj-accordion-title>T</mj-accordion-title><mj-accordion-text>X</mj-accordion-text></mj-accordion-element></mj-accordion>'
            . '<mj-carousel><mj-carousel-image src="a.png" /></mj-carousel></mj-column></mj-section></mj-body></mjml>');

        self::assertSame(2, substr_count($html, 'border-bottom:7px solid pink;'));
        self::assertStringContainsString('border-radius:1px;', $html);
        self::assertStringContainsString('overflow:hidden;width:40px;', $html);
    }
}
