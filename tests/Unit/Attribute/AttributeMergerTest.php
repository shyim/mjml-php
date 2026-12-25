<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Attribute;

use MjmlPHP\Attribute\AttributeMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttributeMergerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function shorthandColorProvider(): iterable
    {
        yield 'lowercase shorthand' => ['#abc', '#aabbcc'];
        yield 'uppercase shorthand' => ['#ABC', '#AABBCC'];
        yield 'mixed case shorthand' => ['#AbC', '#AAbbCC'];
        yield 'white shorthand' => ['#fff', '#ffffff'];
        yield 'black shorthand' => ['#000', '#000000'];
    }

    #[DataProvider('shorthandColorProvider')]
    public function testExpandsShorthandHexColor(string $input, string $expected): void
    {
        $result = AttributeMerger::merge(
            ['color' => $input],
            ['color' => 'color'],
        );

        self::assertSame($expected, $result['color']);
    }

    public function testLeavesSixDigitHexColorUnchanged(): void
    {
        $result = AttributeMerger::merge(
            ['color' => '#aabbcc'],
            ['color' => 'color'],
        );

        self::assertSame('#aabbcc', $result['color']);
    }

    public function testLeavesNonHexColorUnchanged(): void
    {
        $result = AttributeMerger::merge(
            [
                'color' => 'red',
                'background-color' => 'rgb(1, 2, 3)',
            ],
            [
                'color' => 'color',
                'background-color' => 'color',
            ],
        );

        self::assertSame('red', $result['color']);
        self::assertSame('rgb(1, 2, 3)', $result['background-color']);
    }

    public function testLeavesInvalidShorthandUnchanged(): void
    {
        $result = AttributeMerger::merge(
            [
                'color' => '#abcd',
                'background-color' => '#xyz',
            ],
            [
                'color' => 'color',
                'background-color' => 'color',
            ],
        );

        self::assertSame('#abcd', $result['color']);
        self::assertSame('#xyz', $result['background-color']);
    }

    public function testDoesNotExpandShorthandForNonColorAttributes(): void
    {
        $result = AttributeMerger::merge(
            [
                'border' => '#abc',
                'color' => null,
            ],
            [
                'border' => 'string',
                'color' => 'color',
            ],
        );

        self::assertSame('#abc', $result['border']);
        self::assertNull($result['color']);
    }

    public function testPassesUnknownAttributesThroughUnchanged(): void
    {
        $result = AttributeMerger::merge(
            ['css-class' => 'my-class'],
            ['color' => 'color'],
        );

        self::assertSame('my-class', $result['css-class']);
    }
}
