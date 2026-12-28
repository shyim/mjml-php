<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;

final class WarningsTest extends AbstractIntegrationTest
{
    private const MJML = '<mjml><mj-body><mj-section><mj-column><mj-button href="WhatsApp://send?text=hi">Share</mj-button>'
        . '<mj-button href="javascript:alert(1)">Bad</mj-button></mj-column></mj-section></mj-body></mjml>';

    public function testReportsReplacedUrls(): void
    {
        $result = Mjml::render(self::MJML);

        self::assertStringNotContainsString('WhatsApp:', $result->html);
        self::assertCount(2, $result->warnings);
        self::assertStringContainsString('Replaced the href "WhatsApp://send?text=hi" of <mj-button>', $result->warnings[0]);
    }

    public function testAllowsConfiguredUrlSchemes(): void
    {
        $result = Mjml::render(self::MJML, new MjmlOptions(allowedUrlSchemes: ['whatsapp:']));

        self::assertStringContainsString('href="WhatsApp://send?text=hi"', $result->html);
        self::assertStringNotContainsString('javascript:', $result->html);
        self::assertCount(1, $result->warnings);
    }

    public function testReportsUnsupportedOptions(): void
    {
        $result = Mjml::render('<mjml><mj-body></mj-body></mjml>', new MjmlOptions(
            minifyOptions: ['minifySvg' => true, 'minifyJs' => false, 'mergeStyles' => true],
            juiceOptions: ['webResources' => [], 'removeStyleTags' => true],
        ));

        self::assertSame([
            'Ignored the unsupported key "webResources" in juiceOptions.',
            'Ignored the unsupported key "minifySvg" in minifyOptions.',
        ], $result->warnings);
    }
}
