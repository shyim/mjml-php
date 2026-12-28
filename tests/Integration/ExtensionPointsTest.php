<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Component\ComponentInterface;
use MjmlPHP\Component\ComponentRegistry;
use MjmlPHP\Component\HeadComponent;
use MjmlPHP\Hook\AbstractPipelineHooks;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Parser\Node;
use MjmlPHP\Validation\Rule\ValidationRuleInterface;
use MjmlPHP\Validation\ValidationError;
use MjmlPHP\Validation\ValidationException;
use MjmlPHP\Validation\ValidationLevel;
use PHPUnit\Framework\TestCase;

final class ExtensionPointsTest extends TestCase
{
    private const BADGE_IN_COLUMN = '<mjml><mj-body><mj-section><mj-column><mj-badge>New</mj-badge><mj-text>Text</mj-text></mj-column></mj-section></mj-body></mjml>';
    private const BADGE_IN_HERO = '<mjml><mj-body><mj-hero><mj-badge>New</mj-badge><mj-text>Text</mj-text></mj-hero></mj-body></mjml>';

    public function testComponentDependenciesPassStrictValidation(): void
    {
        $result = Mjml::render(self::BADGE_IN_COLUMN, components: [Badge::class]);

        self::assertStringContainsString('<span>New</span>', $result->html);
    }

    public function testUndeclaredParentIsStillRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('mj-badge cannot be used inside mj-hero, only inside: mj-attributes, mj-column');

        Mjml::render(self::BADGE_IN_HERO, components: [Badge::class]);
    }

    public function testRegisteredDependenciesExtendExistingRules(): void
    {
        $mjml = (new Mjml())
            ->registerComponent(Badge::class)
            ->registerDependencies(['mj-hero' => ['mj-badge']]);

        self::assertStringContainsString('<span>New</span>', $mjml->toHtml(self::BADGE_IN_HERO)->html);
        self::assertStringContainsString('<span>New</span>', $mjml->toHtml(self::BADGE_IN_COLUMN)->html);
    }

    public function testCustomHeadComponentPassesStrictValidation(): void
    {
        $result = Mjml::render(
            '<mjml><mj-head><mj-brand /></mj-head><mj-body></mj-body></mjml>',
            components: [BrandHead::class],
        );

        self::assertStringContainsString('<title>Brand</title>', $result->html);
    }

    public function testComponentThatCannotRenderIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(UnrenderableComponent::class);

        (new Mjml())->registerComponent(UnrenderableComponent::class);
    }

    public function testValidationRuleThrowsInStrictMode(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Text is forbidden (mj-text)');

        (new Mjml())
            ->registerComponent(Badge::class)
            ->addValidationRule(new NoTextRule())
            ->toHtml(self::BADGE_IN_COLUMN);
    }

    public function testValidationRuleRunsAlongsideBuiltInRulesInSoftMode(): void
    {
        $result = (new Mjml(new MjmlOptions(validationLevel: ValidationLevel::Soft)))
            ->addValidationRule(new NoTextRule())
            ->toHtml(self::BADGE_IN_COLUMN);

        self::assertSame(
            ["Element mj-badge doesn't exist or is not registered", 'Text is forbidden'],
            array_column($result->errors, 'message'),
        );
    }

    public function testValidationRuleIsSkippedWithoutValidation(): void
    {
        $result = (new Mjml(new MjmlOptions(validationLevel: ValidationLevel::Skip)))
            ->addValidationRule(new NoTextRule())
            ->toHtml(self::BADGE_IN_COLUMN);

        self::assertSame([], $result->errors);
    }

    public function testAbstractHooksLeaveOutputUntouched(): void
    {
        $source = '<mjml><mj-body><mj-section><mj-column><mj-text>Text</mj-text></mj-column></mj-section></mj-body></mjml>';

        self::assertSame(
            Mjml::render($source)->html,
            (new Mjml())->addHook(new class extends AbstractPipelineHooks {})->toHtml($source)->html,
        );
    }
}

final class Badge extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-badge';
    }

    public static function allowedAttributes(): array
    {
        return [];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public static function isEndingTag(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return ['mj-column' => ['mj-badge']];
    }

    public function render(): string
    {
        return '<span>' . $this->getContent() . '</span>';
    }
}

final class BrandHead extends HeadComponent
{
    public static function getComponentName(): string
    {
        return 'mj-brand';
    }

    public static function allowedAttributes(): array
    {
        return [];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public static function dependencies(): array
    {
        return ['mj-head' => ['mj-brand']];
    }

    public function handler(): void
    {
        $this->globalContext->setTitle('Brand');
    }
}

final class UnrenderableComponent implements ComponentInterface
{
    public static function getComponentName(): string
    {
        return 'mj-unrenderable';
    }

    public static function allowedAttributes(): array
    {
        return [];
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

final class NoTextRule implements ValidationRuleInterface
{
    public function validate(Node $node, ComponentRegistry $registry): ?ValidationError
    {
        return $node->tagName === 'mj-text' ? new ValidationError('Text is forbidden', $node->tagName) : null;
    }
}
