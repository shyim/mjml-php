<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Component\BodyComponent;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use MjmlPHP\Tests\Integration\AbstractIntegrationTest;
use MjmlPHP\Validation\ValidationLevel;

final class CustomComponentTest extends AbstractIntegrationTest
{
    public function testCustomComponentCanBeRegisteredViaStaticRender(): void
    {
        $mjml = '<mjml><mj-body><mj-section><mj-column><mj-custom color="#ff0000">Hello custom</mj-custom></mj-column></mj-section></mj-body></mjml>';

        $html = Mjml::render(
            $mjml,
            new MjmlOptions(validationLevel: ValidationLevel::Skip),
            [MjCustomGreeting::class],
        )->html;

        self::assertStringContainsString('<div class="greeting" style="color:#ff0000;">Hello custom</div>', $html);
    }

    public function testChildContextsKeepRawAndUnknownSiblingPositions(): void
    {
        $html = Mjml::render(
            '<mjml><mj-body><mj-section><mj-column><mj-context-container mj-class="current">'
            . '<mj-raw><i>raw</i></mj-raw><mj-unknown /><mj-context-probe />'
            . '<mj-context-probe color="#abc" /><mj-raw><i>last</i></mj-raw>'
            . '</mj-context-container></mj-column></mj-section></mj-body></mjml>',
            new MjmlOptions(validationLevel: ValidationLevel::Skip),
            [MjContextContainer::class, MjContextProbe::class],
        )->html;

        self::assertStringContainsString('<b>[2,5,2,false,false,"current","321.5px","7px",2.5,"3%","rtl",true,"#ff0000"]</b>', $html);
        self::assertStringContainsString('<b>[3,5,2,false,false,"current","321.5px","7px",2.5,"3%","rtl",true,"#aabbcc"]</b>', $html);
        self::assertStringContainsString('<i>raw</i>', $html);
        self::assertStringContainsString('<i>last</i>', $html);
    }

    public function testCustomComponentCanBeRegisteredOnInstance(): void
    {
        $mjml = new Mjml(new MjmlOptions(validationLevel: ValidationLevel::Skip));
        $mjml->registerComponent(MjCustomGreeting::class);

        $html = $mjml->toHtml(
            '<mjml><mj-body><mj-section><mj-column><mj-custom>Instance custom</mj-custom></mj-column></mj-section></mj-body></mjml>',
        )->html;

        self::assertStringContainsString('<div class="greeting" style="color:#000000;">Instance custom</div>', $html);
    }
}

final class MjContextContainer extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-context-container';
    }

    public static function allowedAttributes(): array
    {
        return [];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public function getChildContext(): RenderContext
    {
        return new RenderContext(containerWidth: '321.5px', sectionGap: '7px', columnGap: 2.5, gutter: '3%', direction: 'rtl', isInGroup: true);
    }

    public function render(): string
    {
        return $this->renderChildren(
            attributes: ['color' => '#ff0000'],
            renderer: static fn(BodyComponent $component): string => $component->render(),
        );
    }
}

final class MjContextProbe extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-context-probe';
    }

    public static function allowedAttributes(): array
    {
        return ['color' => 'color'];
    }

    public static function defaultAttributes(): array
    {
        return [];
    }

    public function render(): string
    {
        $context = $this->renderContext;

        return '<b>' . json_encode([
            $context->index, $context->sibling, $context->nonRawSiblings, $context->first, $context->last,
            $context->parentMjClass, $context->containerWidth, $context->sectionGap, $context->columnGap,
            $context->gutter, $context->direction, $context->isInGroup, $this->getAttribute('color'),
        ]) . '</b>';
    }
}

final class MjCustomGreeting extends BodyComponent
{
    public static function getComponentName(): string
    {
        return 'mj-custom';
    }

    public static function allowedAttributes(): array
    {
        return ['color' => 'color'];
    }

    public static function defaultAttributes(): array
    {
        return ['color' => '#000000'];
    }

    public static function isEndingTag(): bool
    {
        return true;
    }

    public static function isRawElement(): bool
    {
        return false;
    }

    protected function getStyles(): array
    {
        return [
            'div' => [
                'color' => $this->getAttribute('color'),
            ],
        ];
    }

    public function render(): string
    {
        return '<div' . $this->htmlAttributes([
            'class' => 'greeting',
            'style' => 'div',
        ]) . '>' . $this->getContent() . '</div>';
    }
}
