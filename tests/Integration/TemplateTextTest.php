<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplateTextTest extends TestCase
{
    private const HEADS = [
        'inline style' => '<mj-style inline="inline">p { color: red; }</mj-style>',
        'html attributes' => '<mj-html-attributes><mj-selector path="p"><mj-html-attribute name="data-id">1</mj-html-attribute></mj-selector></mj-html-attributes>',
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function expressions(): iterable
    {
        $cases = [
            'blade arrow' => '{{ $user->name }}',
            'blade raw' => '{!! $user->bio !!}',
            'ampersands' => '{{ a && b }}',
            'comparison' => '{% if a <b and c > d %}',
            'markup in a string' => '{{ "<b>x</b>"|raw }}',
            'erb' => '<%= user && user.name %>',
            'array access' => '[[ a > b ]]',
            'multiline' => "{{ a\n  > b }}",
        ];

        foreach (self::HEADS as $headName => $head) {
            foreach ($cases as $name => $expression) {
                yield "{$headName}: {$name}" => [$head, $expression];
            }
        }

        yield 'both' => [implode('', self::HEADS), '{{ $user->name && b }}'];
    }

    #[DataProvider('expressions')]
    public function testExpressionsInTextAreKept(string $head, string $expression): void
    {
        self::assertStringContainsString(">Hi {$expression}!</p>", $this->render($head, "<p>Hi {$expression}!</p>"));
    }

    public function testCustomDelimitersAreKept(): void
    {
        $options = new MjmlOptions(templateSyntax: [['prefix' => '@(', 'suffix' => ')@']]);

        foreach (self::HEADS as $head) {
            self::assertStringContainsString('@( a > b )@', $this->render($head, '<p>@( a > b )@</p>', $options));
        }
    }

    public function testStylesStillApplyAroundExpressions(): void
    {
        $html = $this->render(
            self::HEADS['inline style'],
            '<p>{{ unclosed</p><p title="{{ a }}">{% if x > 1 %}<p>in</p>{% endif %}</p><p>{{ b > c }}</p>',
        );

        self::assertStringContainsString('<p style="color: red;">{{ unclosed</p>', $html);
        self::assertStringContainsString('<p title="{{ a }}" style="color: red;">{% if x > 1 %}</p>', $html);
        self::assertStringContainsString('<p style="color: red;">in</p>', $html);
        self::assertStringContainsString('<p style="color: red;">{{ b > c }}</p>', $html);
    }

    public function testTextOutsideExpressionsIsStillEscaped(): void
    {
        self::assertStringContainsString('a &lt; b &amp; c', $this->render(self::HEADS['inline style'], '<p>a &lt; b &amp; c {{ d }}</p>'));
    }

    private function render(string $head, string $content, ?MjmlOptions $options = null): string
    {
        return Mjml::render("<mjml><mj-head>{$head}</mj-head><mj-body><mj-section><mj-column><mj-text>{$content}</mj-text></mj-column></mj-section></mj-body></mjml>", $options)->html;
    }
}
