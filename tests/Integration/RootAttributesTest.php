<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;

final class RootAttributesTest extends AbstractIntegrationTest
{
    private const BODY = '<mj-body><mj-section><mj-column><mj-text>Hallo</mj-text></mj-column></mj-section></mj-body>';

    public function testRootLangAndDirAppliedToHtmlAndBodyWrapper(): void
    {
        $html = Mjml::render('<mjml lang="de" dir="rtl">' . self::BODY . '</mjml>')->html;

        self::assertSame('de', $this->extractAttribute($html, 'html', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'html', 'dir'));
        self::assertSame('de', $this->extractAttribute($html, 'div[role="article"]', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'div[role="article"]', 'dir'));
    }

    public function testRootAttributesOverrideOptions(): void
    {
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            language: 'fr',
            dir: 'ltr',
        );

        $html = Mjml::render('<mjml lang="de" dir="rtl">' . self::BODY . '</mjml>', $options)->html;

        self::assertSame('de', $this->extractAttribute($html, 'html', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'html', 'dir'));
        self::assertSame('de', $this->extractAttribute($html, 'div[role="article"]', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'div[role="article"]', 'dir'));
    }

    public function testOptionsUsedWhenRootAttributesOmitted(): void
    {
        $options = new MjmlOptions(
            validationLevel: ValidationLevel::Skip,
            language: 'fr',
            dir: 'rtl',
        );

        $html = Mjml::render('<mjml>' . self::BODY . '</mjml>', $options)->html;

        self::assertSame('fr', $this->extractAttribute($html, 'html', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'html', 'dir'));
        self::assertSame('fr', $this->extractAttribute($html, 'div[role="article"]', 'lang'));
        self::assertSame('rtl', $this->extractAttribute($html, 'div[role="article"]', 'dir'));
    }

    public function testEmptyRootAttributesFallBackToDefaults(): void
    {
        $html = $this->renderMjml('<mjml lang="" dir="">' . self::BODY . '</mjml>');

        self::assertSame('und', $this->extractAttribute($html, 'html', 'lang'));
        self::assertSame('auto', $this->extractAttribute($html, 'html', 'dir'));
    }

    public function testOwaDesktopEmitsOwaMediaQueryStyle(): void
    {
        $html = $this->renderMjml('<mjml owa="desktop">' . self::BODY . '</mjml>');

        self::assertStringContainsString(
            "<style type=\"text/css\">\n[owa] .mj-column-per-100 { width: 100% !important; max-width: 100%; }\n</style>",
            $html,
        );
    }

    public function testOwaNotDesktopDoesNotEmitOwaMediaQueryStyle(): void
    {
        $html = $this->renderMjml('<mjml owa="mobile">' . self::BODY . '</mjml>');

        self::assertStringNotContainsString('[owa] .mj-column-per-100', $html);
    }

    public function testOwaOmittedDoesNotEmitOwaMediaQueryStyle(): void
    {
        $html = $this->renderMjml('<mjml>' . self::BODY . '</mjml>');

        self::assertStringNotContainsString('[owa] .mj-column-per-100', $html);
    }
}
