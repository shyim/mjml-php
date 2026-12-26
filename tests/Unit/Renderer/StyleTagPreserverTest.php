<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Renderer;

use MjmlPHP\Renderer\PostProcessor\StyleTagPreserver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StyleTagPreserverTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function rules(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'inlinable rule' => ['.x {color:red}', ''];
        yield 'first selector is preserved' => ['.x:hover, .x {color:red}', '.x:hover, .x {color:red}'];
        yield 'later pseudo selector does not preserve the rule' => ['.x, .x:hover {color:red}', ''];
        yield 'unsupported at-rules' => ['@supports(display:grid){.x{display:grid}} @page{margin:0}', ''];
        yield 'completed rules keep raw bytes' => [
            '/* leading */ @media print { .x { content:"}"; } } .x:hover { color:red; } .broken {',
            "@media print { .x { content:\"}\"; } }\n.x:hover { color:red; }",
        ];
        yield 'font face and prefixed keyframes' => [
            '@font-face {font-family:X;src:url(x.woff)} @-webkit-keyframes spin {from{opacity:0}to{opacity:1}}',
            "@font-face {font-family:X;src:url(x.woff)}\n@-webkit-keyframes spin {from{opacity:0}to{opacity:1}}",
        ];
    }

    #[DataProvider('rules')]
    public function testRetentionPolicyPreservesRawRules(string $css, string $expected): void
    {
        self::assertSame($expected, StyleTagPreserver::preserve($css));
    }
}
