<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\TemplateSyntax;
use MjmlPHP\RenderException;
use PHPUnit\Framework\TestCase;

final class TemplateSyntaxTest extends TestCase
{
    public function testDefaultSyntaxesIncludeMustacheAndBracketForms(): void
    {
        self::assertSame(
            [
                ['prefix' => '{{', 'suffix' => '}}'],
                ['prefix' => '[[', 'suffix' => ']]'],
            ],
            TemplateSyntax::defaultSyntaxes(),
        );
    }

    public function testResolveCustomSyntaxesAndIgnoreInvalidEntries(): void
    {
        $resolved = TemplateSyntax::resolve([
            ['prefix' => '<<', 'suffix' => '>>'],
            ['prefix' => '', 'suffix' => '!!'],
            ['prefix' => 'only-prefix'],
            'not-an-array',
        ]);

        self::assertSame([['prefix' => '<<', 'suffix' => '>>']], $resolved);
    }

    public function testResolveFallsBackToDefaultsWhenNothingUsable(): void
    {
        self::assertSame(
            TemplateSyntax::defaultSyntaxes(),
            TemplateSyntax::resolve([['prefix' => '', 'suffix' => '']]),
        );
    }

    public function testProtectAndRestoreRoundTripsTokens(): void
    {
        $syntaxes = TemplateSyntax::defaultSyntaxes();
        $content = 'color: {{ primaryColor }}; font-weight: [[ fontWeight ]];';

        $protected = TemplateSyntax::protect($content, $syntaxes);

        self::assertStringNotContainsString('{{ primaryColor }}', $protected['content']);
        self::assertStringNotContainsString('[[ fontWeight ]]', $protected['content']);
        self::assertSame($content, TemplateSyntax::restore($protected['content'], $protected['tokens']));
    }

    public function testValidateThrowsOnUnbalancedDelimiters(): void
    {
        try {
            TemplateSyntax::validateCssInHtml(
                '<div style="color: {{ primaryColor;"></div>',
                TemplateSyntax::defaultSyntaxes(),
                false,
                'CSS minification',
            );
            self::fail('Expected RenderException for unbalanced template delimiters.');
        } catch (RenderException $exception) {
            self::assertStringContainsString(
                'Unbalanced template delimiters found in CSS: {{…}} (1 open, 0 close).',
                $exception->getMessage(),
            );
            self::assertStringContainsString('minifyOptions.minifyCSS = false', $exception->getMessage());
        }
    }

    public function testValidateThrowsWhenBlockAndValueSyntaxAreMixed(): void
    {
        $html = '<div style="color: {{ value }};"></div><style>{{block}}</style>';

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('Mixed variable syntax detected.');

        TemplateSyntax::validateCssInHtml(
            $html,
            TemplateSyntax::defaultSyntaxes(),
            false,
            'CSS minification',
        );
    }

    public function testValidateAllowsMixedSyntaxWhenEnabled(): void
    {
        $html = '<div style="color: {{ value }};"></div><style>{{block}}</style>';

        TemplateSyntax::validateCssInHtml(
            $html,
            TemplateSyntax::defaultSyntaxes(),
            true,
            'CSS minification',
        );

        $this->addToAssertionCount(1);
    }

    public function testValidateAllowsPropertyAndValueSyntaxWithoutBlockSyntax(): void
    {
        $html = '<div style="color: {{ value }}; [[ fontTag ]]: bold;"></div>';

        TemplateSyntax::validateCssInHtml(
            $html,
            TemplateSyntax::defaultSyntaxes(),
            false,
            'CSS minification',
        );

        $this->addToAssertionCount(1);
    }

    public function testValidateUsesCustomSyntaxes(): void
    {
        $syntaxes = [['prefix' => '<<', 'suffix' => '>>']];

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('Unbalanced template delimiters found in CSS: <<…>> (1 open, 0 close).');

        TemplateSyntax::validateCssInHtml(
            '<div style="color: << primaryColor;"></div>',
            $syntaxes,
            false,
            'beautification',
        );
    }
}
