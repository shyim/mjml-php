<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration\Component;

use MjmlPHP\Component\BodyComponent;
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
