<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\Mjml;
use MjmlPHP\MjmlOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplateUrlTest extends TestCase
{
    private const HEADS = [
        'inline style' => '<mj-style inline="inline">a { color: red; }</mj-style>',
        'html attributes' => '<mj-html-attributes><mj-selector path="a"><mj-html-attribute name="data-id">1</mj-html-attribute></mj-selector></mj-html-attributes>',
    ];

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function urls(): iterable
    {
        $cases = [
            'twig' => ['<a href="{{ url }}">x</a>', 'href="{{ url }}"'],
            'twig block' => ['<a href="{% if a %}b{% endif %}">x</a>', 'href="{% if a %}b{% endif %}"'],
            'blade arrow' => ['<a href="{{ $user->url }}">x</a>', 'href="{{ $user->url }}"'],
            'query string' => ['<a href="https://example.com/?a={{ id }}&amp;b=ü">x</a>', 'href="https://example.com/?a={{ id }}&amp;b=ü"'],
            'image' => ['<a href="#">x</a><img src="{{ asset(\'a b.png\') }}">', 'src="{{ asset(\'a b.png\') }}"'],
        ];

        foreach (self::HEADS as $headName => $head) {
            foreach ($cases as $name => [$content, $expected]) {
                yield "{$headName}: {$name}" => [$head, "<mj-text>{$content}</mj-text>", $expected];
            }

            yield "{$headName}: button" => [$head, '<mj-button href="{{ url }}">x</mj-button>', 'href="{{ url }}"'];
        }

        yield 'both' => [implode('', self::HEADS), '<mj-text><a href="{{ url }}">x</a></mj-text>', 'href="{{ url }}"'];
    }

    #[DataProvider('urls')]
    public function testUrlsAreNotPercentEncoded(string $head, string $content, string $expected): void
    {
        $mjml = "<mjml><mj-head>{$head}</mj-head><mj-body><mj-section><mj-column>{$content}</mj-column></mj-section></mj-body></mjml>";

        self::assertStringContainsString($expected, Mjml::render($mjml)->html);
        self::assertStringContainsString($expected, Mjml::render($mjml, new MjmlOptions(minify: true))->html);
    }

    /**
     * Not minified: the minifier always writes double quotes as &quot;.
     */
    public function testDoubleQuotesInsideTemplateUrlsAreKept(): void
    {
        foreach (self::HEADS as $head) {
            $mjml = "<mjml><mj-head>{$head}</mj-head><mj-body><mj-section><mj-column><mj-text><a href='{{ path(\"home\") }}'>x</a></mj-text></mj-column></mj-section></mj-body></mjml>";

            self::assertStringContainsString('href=\'{{ path("home") }}\'', Mjml::render($mjml)->html);
        }
    }
}
