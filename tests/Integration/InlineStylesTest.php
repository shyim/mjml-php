<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Integration;

use MjmlPHP\MjmlOptions;
use MjmlPHP\Mjml;
use PHPUnit\Framework\Attributes\DataProvider;

/** Expected values are what MJML 5.4.1 renders, unless a test says otherwise. */
final class InlineStylesTest extends AbstractIntegrationTest
{
    /** @return iterable<string, array{string, string, string}> */
    public static function inlinedContent(): iterable
    {
        yield 'php tags' => ['.t{color:red}', '<?= $user->name ?><?php if ($a > 1): ?>x<?php endif ?>', '<?= $user->name ?><?php if ($a > 1): ?>x<?php endif ?>'];
        yield 'ampersands in attributes' => ['.t{color:red}', '<a href="{{ a && b }}">x</a>', '<a href="{{ a && b }}">x</a>'];
        yield 'no added whitespace' => ['.t{color:red}', '<div>a</div><div>b</div>', '<div>a</div><div>b</div>'];
        yield 'entities' => ['.t{color:red}', 'a&nbsp;&copy;', 'a&nbsp;&copy;'];
        yield 'semicolon in a url' => ['.t b{background:url("a;b.png");letter-spacing:1px}', '<b>x</b>', '<b style="background: url(\'a;b.png\'); letter-spacing: 1px;">x</b>'];
        yield 'rule after an import' => ['@import url(a.css); .t b{letter-spacing:1px}', '<b>x</b>', '<b style="letter-spacing: 1px;">x</b>'];
        yield 'background attribute' => ['.t td{background-image:url(https://example.com/a.png)}', '<table><tr><td>x</td></tr></table>', 'background="https://example.com/a.png"'];
        yield 'positional selector' => ['.t li:eq(1){color:red}', '<ul><li>a</li><li>b</li></ul>', '<li>a</li><li style="color: red;">b</li>'];
        yield 'contains' => ['.t li:contains(b){color:red}', '<ul><li>a</li><li>b</li></ul>', '<li>a</li><li style="color: red;">b</li>'];
        yield 'has' => ['.t p:has(b){color:red}', '<p>a</p><p><b>b</b></p>', '<p>a</p><p style="color: red;"><b>b</b></p>'];
    }

    #[DataProvider('inlinedContent')]
    public function testContentAroundInlinedStyles(string $css, string $content, string $expected): void
    {
        self::assertStringContainsString($expected, $this->renderInline($css, $content));
    }

    public function testStylesTheBody(): void
    {
        self::assertMatchesRegularExpression('/<body style="[^"]*color: red;/', $this->renderInline('body{color:red}', 'x'));
    }

    public function testInsertsPseudoElements(): void
    {
        $html = $this->renderInline('.t b::before{content:"> ";color:red}', '<b>x</b>', new MjmlOptions(juiceOptions: ['inlinePseudoElements' => true]));

        self::assertMatchesRegularExpression('~<b><span[^>]*color: red;[^>]*>&gt; </span>x</b>~', $html);
        self::assertStringNotContainsString('&gt; ', $this->renderInline('.t b::before{content:"> "}', '<b>x</b>'));
    }

    public function testKeepsRulesThatCannotBeInlined(): void
    {
        $css = '@media (max-width:1px){.t{color:blue}}';

        self::assertStringNotContainsString('color:blue', $this->renderInline($css, 'x'));
        self::assertMatchesRegularExpression(
            '~<style[^>]*>\s*@media \(max-width:1px\)\s*\{[^<]*color:\s*blue~',
            $this->renderInline($css, 'x', new MjmlOptions(juiceOptions: ['insertPreservedExtraCss' => true])),
        );
    }

    public function testKeepsCustomTemplateCode(): void
    {
        $options = new MjmlOptions(juicePreserveTags: ['custom' => ['start' => '<#', 'end' => '#>']]);

        self::assertStringContainsString('<# if a > b #>x', $this->renderInline('.t{color:red}', '<# if a > b #>x', $options));
    }

    private function renderInline(string $css, string $content, ?MjmlOptions $options = null): string
    {
        return Mjml::render(
            '<mjml><mj-head><mj-style inline="inline">' . $css . '</mj-style></mj-head><mj-body><mj-section><mj-column>'
            . '<mj-text css-class="t">' . $content . '</mj-text></mj-column></mj-section></mj-body></mjml>',
            $options,
        )->html;
    }
}
