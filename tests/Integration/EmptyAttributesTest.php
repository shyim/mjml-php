<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Validation\ValidationLevel;
use PHPUnit\Framework\Attributes\DataProvider;

final class EmptyAttributesTest extends AbstractIntegrationTest
{
    /** @return iterable<string, array{string, string}> */
    public static function emptyAttributes(): iterable
    {
        yield 'image link' => ['<mj-image src="a.png" %s />', 'href=""'];
        yield 'image width' => ['<mj-image src="a.png" %s />', 'width=""'];
        yield 'automatic image width' => ['<mj-image src="a.png" %s />', 'width="auto"'];
        yield 'image padding' => ['<mj-image src="a.png" padding="10px" %s />', 'padding-left=""'];
        yield 'social link' => ['<mj-social><mj-social-element name="facebook" %s>x</mj-social-element></mj-social>', 'href=""'];
        yield 'button width' => ['<mj-button %s>x</mj-button>', 'width=""'];
        yield 'automatic button width' => ['<mj-button %s>x</mj-button>', 'width="auto"'];
        yield 'text height' => ['<mj-text %s>x</mj-text>', 'height=""'];
        yield 'accordion font' => ['<mj-accordion font-family="Arial"><mj-accordion-element %s><mj-accordion-title>x</mj-accordion-title></mj-accordion-element></mj-accordion>', 'font-family=""'];
    }

    #[DataProvider('emptyAttributes')]
    public function testEmptyAttributeCountsAsMissing(string $content, string $attribute): void
    {
        $without = $this->renderColumn(sprintf($content, ''));
        $with = $this->renderColumn(sprintf($content, $attribute));

        // The value itself may show up, but must not change any size, link or style
        self::assertSame($without, str_replace(['width:auto;', ' width="auto"'], '', $with));
    }

    public function testEmptySectionAndGroupAttributes(): void
    {
        $section = $this->render('<mj-section background-url=""><mj-column><mj-text>x</mj-text></mj-column></mj-section>');
        self::assertStringNotContainsString("url('')", $section);

        $position = $this->render('<mj-section background-url="b.png" background-position="left top" background-position-x=""><mj-column><mj-text>x</mj-text></mj-column></mj-section>');
        self::assertStringContainsString('background-position:left top', $position);

        $group = $this->render('<mj-section><mj-group width=""><mj-column><mj-text>x</mj-text></mj-column></mj-group></mj-section>');
        self::assertStringContainsString('mj-column-per-100', $group);
    }

    public function testZeroIconSizeIsKept(): void
    {
        self::assertStringContainsString('width="0"', $this->renderColumn('<mj-social icon-size="0"><mj-social-element name="facebook">x</mj-social-element></mj-social>'));
    }

    private function renderColumn(string $content): string
    {
        return $this->render("<mj-section><mj-column>{$content}</mj-column></mj-section>");
    }

    private function render(string $body): string
    {
        return Mjml::render("<mjml><mj-body>{$body}</mj-body></mjml>", new MjmlOptions(validationLevel: ValidationLevel::Skip))->html;
    }
}
