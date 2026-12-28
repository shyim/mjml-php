<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use MjmlPHP\Helper\WidthParser;

final class WidthParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, float, string}>
     */
    public static function widthProvider(): iterable
    {
        yield '1px' => ['1px', 1.0, 'px'];
        yield '33.3px' => ['33.3px', 33.0, 'px']; // parseInt truncates decimals for px
        yield '33.3%' => ['33.3%', 33.0, '%'];
        yield '100%' => ['100%', 100.0, '%'];
        yield 'no unit' => ['300', 300.0, 'px'];
        yield 'auto' => ['auto', 0.0, 'auto'];
        yield '600px' => ['600px', 600.0, 'px'];
    }

    #[DataProvider('widthProvider')]
    public function testParse(string $input, float $expectedValue, string $expectedUnit): void
    {
        $result = WidthParser::parse($input);

        self::assertSame($expectedValue, $result['value']);
        self::assertSame($expectedUnit, $result['unit']);
    }

    public function testParseFloatToIntDisabled(): void
    {
        self::assertSame(['value' => 33.3, 'unit' => '%'], WidthParser::parse('33.3%', parseFloatToInt: false));
        // Only percentages can keep their fraction
        self::assertSame(['value' => 33.0, 'unit' => 'px'], WidthParser::parse('33.3px', parseFloatToInt: false));
    }
}
