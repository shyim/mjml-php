<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\CssRuleParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CssRuleParserTest extends TestCase
{
    /** @return iterable<string, array{string, list<array{prelude: string, raw: string}>}> */
    public static function rulesProvider(): iterable
    {
        yield 'empty' => ['', []];
        yield 'trivia only' => [" \n/* comment */\t", []];
        yield 'standalone at-rules are skipped' => [
            '@charset "UTF-8"; @import url("/a;b.css"); .a { color:red; }',
            [['prelude' => '.a', 'raw' => '.a { color:red; }']],
        ];
        yield 'raw rule comments and spacing are preserved' => [
            "/* leading */ .a/* selector */, .b {\n color:red; /* } { */\n}",
            [['prelude' => '.a, .b', 'raw' => ".a/* selector */, .b {\n color:red; /* } { */\n}"]],
        ];
        yield 'nested at-rules and quoted braces' => [
            '@media print { .a { content:"}"; } } .b { color:red; }',
            [
                ['prelude' => '@media print', 'raw' => '@media print { .a { content:"}"; } }'],
                ['prelude' => '.b', 'raw' => '.b { color:red; }'],
            ],
        ];
        $escapedPrelude = <<<'CSS'
        [data-x="a\";{b}"], .a
        CSS;
        yield 'escaped quote keeps selector delimiters literal' => [
            $escapedPrelude . ' { color:red; }',
            [['prelude' => $escapedPrelude, 'raw' => $escapedPrelude . ' { color:red; }']],
        ];
        yield 'unterminated trailing comment keeps completed rules' => [
            '.a { color:red; } /* incomplete',
            [['prelude' => '.a', 'raw' => '.a { color:red; }']],
        ];
        yield 'unterminated trailing block keeps completed rules' => [
            '.a { color:red; } .b { color:blue;',
            [['prelude' => '.a', 'raw' => '.a { color:red; }']],
        ];
        yield 'unterminated selector comment' => ['.a/* incomplete { color:red; }', []];
        yield 'unterminated block quote' => ['.a { content:"incomplete; }', []];
        yield 'empty prelude remains a parsed rule' => [
            '{ color:red; }',
            [['prelude' => '', 'raw' => '{ color:red; }']],
        ];
        yield 'unicode bytes remain unchanged' => [
            '.ümlaut { content:"你好"; }',
            [['prelude' => '.ümlaut', 'raw' => '.ümlaut { content:"你好"; }']],
        ];
    }

    /** @param list<array{prelude: string, raw: string}> $expected */
    #[DataProvider('rulesProvider')]
    public function testRulesPreserveRawBytesAndCompletedPrefixes(string $css, array $expected): void
    {
        self::assertSame($expected, array_map(
            static fn(array $rule): array => ['prelude' => $rule['prelude'], 'raw' => $rule['raw']],
            CssRuleParser::parse($css),
        ));
    }

    public function testRulesProvideTheirBody(): void
    {
        self::assertSame([' content:"}"; ', '.b{}'], array_column(CssRuleParser::parse('.a { content:"}"; } @media x{.b{}}'), 'body'));
    }

    /** @return iterable<string, array{string, list<array{0: string, 1: string}>}> */
    public static function declarationsProvider(): iterable
    {
        yield 'empty' => ['', []];
        yield 'plain declarations preserve colons and empty segments' => [
            ';color:red;;;url:scheme:value;empty:;',
            [['color', 'red'], ['url', 'scheme:value'], ['empty', '']],
        ];
        yield 'plain declarations preserve escaped semicolon behavior' => [
            'value:a\\;b;color:red;',
            [['value', 'a\\'], ['color', 'red']],
        ];
        yield 'plain declarations retain form feeds while trimming other control whitespace' => [
            "\0color:\tred\0;\vwidth:\f100px\r;",
            [['color', 'red'], ['width', "\f100px"]],
        ];
        yield 'duplicates and casing retain their order' => [
            'color:red; COLOR:blue; color:green;',
            [['color', 'red'], ['COLOR', 'blue'], ['color', 'green']],
        ];
        yield 'quoted semicolon and colon' => [
            'content:"a;b:c";width:300px;',
            [['content', '"a;b:c"'], ['width', '300px']],
        ];
        yield 'parentheses and quoted URLs' => [
            'background:url("/a;b:c.svg");padding:calc(1px + (2px));',
            [['background', 'url("/a;b:c.svg")'], ['padding', 'calc(1px + (2px))']],
        ];
        yield 'template braces protect semicolons' => [
            'color:{{ a;b }};padding:1px;',
            [['color', '{{ a;b }}'], ['padding', '1px']],
        ];
        yield 'empty names and values are retained' => [
            'broken; :value;empty:;tail',
            [['', 'value'], ['empty', '']],
        ];
        $escapedValue = <<<'CSS'
        "a\";b"
        CSS;
        yield 'escaped quote protects the following semicolon' => [
            'content:' . $escapedValue . ';color:red;',
            [['content', $escapedValue], ['color', 'red']],
        ];
        yield 'unterminated quote retains the remaining value' => [
            'content:"unfinished;color:red;',
            [['content', '"unfinished;color:red;']],
        ];
        yield 'unmatched closing delimiters do not hide later declarations' => [
            'value:one);other:two};color:red;',
            [['value', 'one)'], ['other', 'two}'], ['color', 'red']],
        ];
        yield 'comment semicolons retain existing declaration behavior' => [
            '/* note; */color:red;',
            [['*/color', 'red']],
        ];
    }

    /** @param list<array{0: string, 1: string}> $expected */
    #[DataProvider('declarationsProvider')]
    public function testDeclarationsPreserveValuesAndOrder(string $style, array $expected): void
    {
        self::assertSame($expected, CssRuleParser::parseDeclarations($style));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function selectorsProvider(): iterable
    {
        yield 'empty' => ['', ['']];
        yield 'whitespace is not trimmed' => ['.a, .b', ['.a', ' .b']];
        yield 'empty pieces are retained' => ['.a,,.b,', ['.a', '', '.b', '']];
        yield 'quoted attribute comma' => ['.a[data-key="a,b"], .b', ['.a[data-key="a,b"]', ' .b']];
        yield 'nested pseudo-class arguments' => ['.a:not(.x,.y), .b', ['.a:not(.x,.y)', ' .b']];
        $escapedSelector = <<<'CSS'
        .a[data-key="a\",b"]
        CSS;
        yield 'escaped quoted comma' => [$escapedSelector . ', .b', [$escapedSelector, ' .b']];
        yield 'unclosed parentheses retain the remaining selector' => ['.a:not(.x,.y, .b', ['.a:not(.x,.y, .b']];
        yield 'unmatched closing delimiters do not hide a separator' => ['.a)], .b', ['.a)]', ' .b']];
    }

    /** @param list<string> $expected */
    #[DataProvider('selectorsProvider')]
    public function testSelectorSplittingPreservesQuotedAndNestedCommas(string $selectors, array $expected): void
    {
        self::assertSame($expected, CssRuleParser::splitSelectors($selectors));
    }
}
