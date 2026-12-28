<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\Fonts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FontsTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>, bool}> */
    public static function usages(): iterable
    {
        yield 'other case' => ['<p style="color:red;font-family:roboto, Arial">x</p>', [], true];
        yield 'inlined style' => ['', ['.a { font-family: ROBOTO; }'], true];
        yield 'only in the text' => ['<p style="font-family:Arial">Roboto</p>', [], false];
        yield 'only in a class name' => ['<p class="roboto" style="font-family:Arial">x</p>', ['.roboto { font-family: Arial; }'], false];
    }

    /** @param list<string> $inlineStyles */
    #[DataProvider('usages')]
    public function testImportsFontsThatAreUsed(string $content, array $inlineStyles, bool $imported): void
    {
        $tags = Fonts::buildFontsTags($content, $inlineStyles, ['Roboto' => 'https://example.com/roboto.css']);

        self::assertSame($imported, str_contains($tags, 'https://example.com/roboto.css'));
    }
}
