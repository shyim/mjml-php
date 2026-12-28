<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Validation;

use MjmlPHP\Component\ComponentInterface;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Parser\MjmlParser;
use MjmlPHP\Validation\ValidationError;
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;
use MjmlPHP\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    /**
     * @param list<class-string<ComponentInterface>> $components
     * @return list<ValidationError>
     */
    private function validate(string $mjml, ?MjmlOptions $options = null, array $components = []): array
    {
        $registry = ComponentRegistry::withDefaults();

        foreach ($components as $componentClass) {
            $registry->register($componentClass);
        }

        $parser = new MjmlParser($registry, $options);
        $root = $parser->parse($mjml);

        return (new Validator($registry))->validate($root);
    }

    /**
     * @param list<ValidationError> $errors
     */
    private static function assertErrorContains(array $errors, string $needle): void
    {
        $messages = array_map(static fn(ValidationError $e): string => $e->message, $errors);

        foreach ($messages as $message) {
            if (str_contains($message, $needle)) {
                self::assertStringContainsString($needle, $message);

                return;
            }
        }

        self::fail("Expected validation error containing '{$needle}', got: " . implode(' | ', $messages));
    }

    public function testHeroIsAllowedInsideWrapper(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-wrapper><mj-hero><mj-text>Hi</mj-text></mj-hero></mj-wrapper></mj-body></mjml>',
        );

        self::assertSame([], $errors);
    }

    public function testHeroIsRejectedInsideColumn(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-section><mj-column><mj-hero><mj-text>Hi</mj-text></mj-hero></mj-column></mj-section></mj-body></mjml>',
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('mj-hero cannot be used inside mj-column', $errors[0]->message);
        self::assertStringContainsString('only inside: mj-attributes, mj-body, mj-wrapper', $errors[0]->message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rawParentProvider(): iterable
    {
        yield 'mjml' => ['<mjml><mj-raw>hi</mj-raw><mj-body></mj-body></mjml>'];
        yield 'mj-group' => ['<mjml><mj-body><mj-section><mj-group><mj-raw>hi</mj-raw></mj-group></mj-section></mj-body></mjml>'];
        yield 'mj-social' => ['<mjml><mj-body><mj-section><mj-column><mj-social><mj-raw>hi</mj-raw></mj-social></mj-column></mj-section></mj-body></mjml>'];
        yield 'mj-accordion' => ['<mjml><mj-body><mj-section><mj-column><mj-accordion><mj-raw>hi</mj-raw></mj-accordion></mj-column></mj-section></mj-body></mjml>'];
        yield 'mj-accordion-element' => ['<mjml><mj-body><mj-section><mj-column><mj-accordion><mj-accordion-element><mj-raw>hi</mj-raw><mj-accordion-title>T</mj-accordion-title><mj-accordion-text>X</mj-accordion-text></mj-accordion-element></mj-accordion></mj-column></mj-section></mj-body></mjml>'];
    }

    #[DataProvider('rawParentProvider')]
    public function testRawIsAllowedInParent(string $mjml): void
    {
        self::assertSame([], $this->validate($mjml));
    }

    public function testRawErrorListsAllValidParents(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-section><mj-column><mj-carousel><mj-raw>hi</mj-raw></mj-carousel></mj-column></mj-section></mj-body></mjml>',
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('mj-raw cannot be used inside mj-carousel', $errors[0]->message);

        foreach (['mjml', 'mj-group', 'mj-social', 'mj-accordion', 'mj-accordion-element'] as $parent) {
            self::assertStringContainsString($parent, $errors[0]->message);
        }
    }

    public function testAttributesAllowsCustomRegisteredComponentDefaults(): void
    {
        $errors = $this->validate(
            '<mjml><mj-head><mj-attributes><mj-custom foo="bar" /></mj-attributes></mj-head><mj-body></mj-body></mjml>',
            null,
            [CustomValidationComponent::class],
        );

        self::assertSame([], $errors);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function internalAttributeLeakProvider(): iterable
    {
        yield 'mj-carousel-image' => [
            '<mjml><mj-body><mj-section><mj-column><mj-carousel><mj-carousel-image src="x.jpg" carouselId="abc" thumbnails="visible" tb-width="10px" /></mj-carousel></mj-column></mj-section></mj-body></mjml>',
            'Attributes carouselId, thumbnails, tb-width are illegal',
        ];
        yield 'mj-navbar-link' => [
            '<mjml><mj-body><mj-section><mj-column><mj-navbar><mj-navbar-link navbarBaseUrl="https://example.com">Link</mj-navbar-link></mj-navbar></mj-column></mj-section></mj-body></mjml>',
            'Attribute navbarBaseUrl is illegal',
        ];
        yield 'mj-accordion-element' => [
            '<mjml><mj-body><mj-section><mj-column><mj-accordion><mj-accordion-element accordion-font-family="Arial"><mj-accordion-title>T</mj-accordion-title><mj-accordion-text>X</mj-accordion-text></mj-accordion-element></mj-accordion></mj-column></mj-section></mj-body></mjml>',
            'Attribute accordion-font-family is illegal',
        ];
        yield 'mj-accordion-title' => [
            '<mjml><mj-body><mj-section><mj-column><mj-accordion><mj-accordion-element><mj-accordion-title element-font-family="Arial" accordion-font-family="Arial" border="1px" icon-align="top" icon-width="16px" icon-height="16px" icon-wrapped-url="u" icon-wrapped-alt="+" icon-unwrapped-url="u2" icon-unwrapped-alt="-" icon-position="left">T</mj-accordion-title><mj-accordion-text>X</mj-accordion-text></mj-accordion-element></mj-accordion></mj-column></mj-section></mj-body></mjml>',
            'Attributes element-font-family, accordion-font-family, border, icon-align, icon-width, icon-height, icon-wrapped-url, icon-wrapped-alt, icon-unwrapped-url, icon-unwrapped-alt, icon-position are illegal',
        ];
        yield 'mj-accordion-text' => [
            '<mjml><mj-body><mj-section><mj-column><mj-accordion><mj-accordion-element><mj-accordion-title>T</mj-accordion-title><mj-accordion-text element-font-family="Arial" accordion-font-family="Arial" border="1px">X</mj-accordion-text></mj-accordion-element></mj-accordion></mj-column></mj-section></mj-body></mjml>',
            'Attributes element-font-family, accordion-font-family, border are illegal',
        ];
    }

    #[DataProvider('internalAttributeLeakProvider')]
    public function testInternalParentPassedAttributesAreRejected(string $mjml, string $expectedError): void
    {
        $errors = $this->validate($mjml);

        self::assertErrorContains($errors, $expectedError);
    }

    public function testHeroRejectsWidthAndContainerBackgroundColor(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-hero width="600px" container-background-color="red"><mj-text>Hi</mj-text></mj-hero></mj-body></mjml>',
        );

        self::assertErrorContains($errors, 'Attributes width, container-background-color are illegal');
    }

    public function testImageRejectsFullWidth(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-section><mj-column><mj-image src="x.jpg" full-width="full-width" /></mj-column></mj-section></mj-body></mjml>',
        );

        self::assertErrorContains($errors, 'Attribute full-width is illegal');
    }

    public function testColorNoneIsRejected(): void
    {
        $errors = $this->validate(
            '<mjml><mj-body><mj-section><mj-column><mj-text color="none">Hi</mj-text></mj-column></mj-section></mj-body></mjml>',
        );

        self::assertCount(1, $errors);
        self::assertStringContainsString('Attribute color has invalid value: none for type color', $errors[0]->message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validSpecialColorProvider(): iterable
    {
        yield 'transparent' => ['transparent'];
        yield 'inherit' => ['inherit'];
    }

    #[DataProvider('validSpecialColorProvider')]
    public function testSpecialColorValuesAreAccepted(string $color): void
    {
        $errors = $this->validate(
            "<mjml><mj-body><mj-section><mj-column><mj-text color=\"{$color}\">Hi</mj-text></mj-column></mj-section></mj-body></mjml>",
        );

        self::assertSame([], $errors);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function includeTypeProvider(): iterable
    {
        yield 'mjml' => [''];
        yield 'html' => [' type="html"'];
        yield 'css' => [' type="css"'];
    }

    #[DataProvider('includeTypeProvider')]
    public function testUnreadableIncludeIsValidationError(string $typeAttribute): void
    {
        $fixtureDir = dirname(__DIR__, 2) . '/Fixtures/validation';
        $mjml = <<<MJML
<mjml>
  <mj-body>
    <mj-section>
      <mj-column>
        <mj-include path="include-unreadable"{$typeAttribute} />
      </mj-column>
    </mj-section>
  </mj-body>
</mjml>
MJML;

        $errors = $this->validate(
            $mjml,
            new MjmlOptions(validationLevel: ValidationLevel::Skip, ignoreIncludes: false, filePath: $fixtureDir),
        );

        self::assertCount(1, $errors);
        self::assertStringStartsWith('mj-include fails to read file : include-unreadable at ', $errors[0]->message);
        self::assertSame('mj-raw', $errors[0]->tagName);
        self::assertSame(5, $errors[0]->line);
    }

    public function testDeniedIncludeRemainsNonErrorComment(): void
    {
        $fixtureDir = dirname(__DIR__, 2) . '/Fixtures/validation';

        $errors = $this->validate(
            '<mjml><mj-body><mj-section><mj-column><mj-include path="../render/outside-denied.mjml" /></mj-column></mj-section></mj-body></mjml>',
            new MjmlOptions(ignoreIncludes: false, filePath: $fixtureDir),
        );

        self::assertSame([], $errors);
    }

    public function testStrictRenderThrowsForUnreadableInclude(): void
    {
        $fixtureDir = dirname(__DIR__, 2) . '/Fixtures/validation';

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('mj-include fails to read file : include-unreadable at ');

        Mjml::render(
            '<mjml><mj-body><mj-section><mj-column><mj-include path="include-unreadable" /></mj-column></mj-section></mj-body></mjml>',
            new MjmlOptions(ignoreIncludes: false, filePath: $fixtureDir),
        );
    }

    public function testIntegersOnlyNeedADigitLikeInMjml(): void
    {
        $table = '<mjml><mj-body><mj-section><mj-column><mj-table cellpadding="%s"><tr><td>x</td></tr></mj-table></mj-column></mj-section></mj-body></mjml>';

        foreach (['10px', '1.5', '-1'] as $value) {
            self::assertSame([], \MjmlPHP\Mjml::render(sprintf($table, $value))->errors);
        }

        $this->expectException(\MjmlPHP\Validation\ValidationException::class);
        \MjmlPHP\Mjml::render(sprintf($table, 'wide'));
    }
}

final class CustomValidationComponent implements ComponentInterface
{
    public static function getComponentName(): string
    {
        return 'mj-custom';
    }

    public static function allowedAttributes(): array
    {
        return ['foo' => 'string'];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public static function isEndingTag(): bool
    {
        return false;
    }

    public static function isRawElement(): bool
    {
        return false;
    }
}
