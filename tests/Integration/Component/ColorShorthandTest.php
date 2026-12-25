<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Tests\Integration\AbstractIntegrationTest;

final class ColorShorthandTest extends AbstractIntegrationTest
{
    public function testShorthandHexColorsAreExpanded(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section background-color="#abc" css-class="section">
              <mj-column>
                <mj-text color="#f00">Hello</mj-text>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertStringContainsString('background-color:#aabbcc', $html);
        self::assertStringContainsString('bgcolor="#aabbcc"', $html);
        self::assertStringContainsString('color:#ff0000', $html);
    }
}
