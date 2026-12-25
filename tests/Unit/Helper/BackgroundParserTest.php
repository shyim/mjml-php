<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Helper;

use MjmlPHP\Helper\BackgroundParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BackgroundParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function positionProvider(): iterable
    {
        yield 'single center' => ['center', 'center', 'center'];
        yield 'single left' => ['left', 'left', 'center'];
        yield 'single right' => ['right', 'right', 'center'];
        yield 'single top' => ['top', 'center', 'top'];
        yield 'single bottom' => ['bottom', 'center', 'bottom'];
        yield 'x then y' => ['left top', 'left', 'top'];
        yield 'y then x' => ['top left', 'left', 'top'];
        yield 'bottom right' => ['bottom right', 'right', 'bottom'];
        yield 'center left' => ['center left', 'left', 'center'];
        yield 'center bottom' => ['center bottom', 'center', 'bottom'];
        yield 'percentages' => ['25% 75%', '25%', '75%'];
        yield 'extra values fall back' => ['left top right', 'center', 'top'];
    }

    #[DataProvider('positionProvider')]
    public function testParsePosition(string $position, string $expectedX, string $expectedY): void
    {
        self::assertSame(
            ['x' => $expectedX, 'y' => $expectedY],
            BackgroundParser::parsePosition($position),
        );
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function percentageProvider(): iterable
    {
        yield 'left' => ['left', true, '0%'];
        yield 'top' => ['top', false, '0%'];
        yield 'center' => ['center', true, '50%'];
        yield 'right' => ['right', true, '100%'];
        yield 'bottom' => ['bottom', false, '100%'];
        yield 'percentage value' => ['12.5%', true, '12.5%'];
        yield 'unknown x fallback' => ['weird', true, '50%'];
        yield 'unknown y fallback' => ['weird', false, '0%'];
    }

    #[DataProvider('percentageProvider')]
    public function testPositionToPercentage(string $value, bool $isX, string $expected): void
    {
        self::assertSame($expected, BackgroundParser::positionToPercentage($value, $isX));
    }

    public function testIsPercentage(): void
    {
        self::assertTrue(BackgroundParser::isPercentage('50%'));
        self::assertTrue(BackgroundParser::isPercentage('12.5%'));
        self::assertFalse(BackgroundParser::isPercentage('50'));
        self::assertFalse(BackgroundParser::isPercentage('50px'));
        self::assertFalse(BackgroundParser::isPercentage('-5%'));
        self::assertFalse(BackgroundParser::isPercentage(''));
    }

    public function testCalculateVmlPositionsWithPercentage(): void
    {
        self::assertSame(
            ['originX' => '0.25', 'posX' => '0.25', 'originY' => '0.75', 'posY' => '0.75'],
            BackgroundParser::calculateVmlPositions('25%', '75%', true),
        );

        self::assertSame(
            ['originX' => '-0.25', 'posX' => '-0.25', 'originY' => '0.25', 'posY' => '0.25'],
            BackgroundParser::calculateVmlPositions('25%', '75%', false),
        );
    }

    public function testCalculateVmlPositionsWithKeywords(): void
    {
        self::assertSame(
            ['originX' => '0.5', 'posX' => '0.5', 'originY' => '0', 'posY' => '0'],
            BackgroundParser::calculateVmlPositions('center', 'top', true),
        );

        self::assertSame(
            ['originX' => '0', 'posX' => '0', 'originY' => '-0.5', 'posY' => '-0.5'],
            BackgroundParser::calculateVmlPositions('left', 'center', false),
        );
    }
}
