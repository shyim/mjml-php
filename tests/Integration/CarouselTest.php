<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

final class CarouselTest extends AbstractIntegrationTest
{
    public function testCarouselThumbnailsDisplayNoneWhenSupported(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-carousel thumbnails="supported">
                  <mj-carousel-image src="https://placehold.co/450x300/333/ccc/png" />
                  <mj-carousel-image src="https://placehold.co/450x300/ccc/000/png" />
                  <mj-carousel-image src="https://placehold.co/450x300/f45e43/fff/png" />
                </mj-carousel>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        $displayValues = $this->collectStyleValues($html, '.mj-carousel-thumbnail', 'display');

        self::assertSame(['none', 'none', 'none'], $displayValues);
    }

    public function testOutlookFallbackConditionalIsNotCorrupted(): void
    {
        $mjml = '
        <mjml>
          <mj-body>
            <mj-section>
              <mj-column>
                <mj-carousel>
                  <mj-carousel-image src="https://example.com/1.jpg" />
                  <mj-carousel-image src="https://example.com/2.jpg" />
                </mj-carousel>
              </mj-column>
            </mj-section>
          </mj-body>
        </mjml>';

        $html = $this->renderMjml($mjml);

        self::assertStringContainsString('<!--[if !mso]><!--><div class="mj-carousel">', $html);
        self::assertStringContainsString('<!--<![endif]--><!--[if mso]><div class="mj-carousel-image mj-carousel-image-1">', $html);
        self::assertStringNotContainsString('<!--[if !mso | IE]>', $html);
        self::assertStringNotContainsString('<!--[if mso | IE]><div class="mj-carousel-image', $html);
        self::assertStringNotContainsString('<!--<div class="mj-carousel-image', $html);
    }
}
