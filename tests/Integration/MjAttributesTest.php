<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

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
}
