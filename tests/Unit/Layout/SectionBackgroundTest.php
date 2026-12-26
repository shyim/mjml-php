<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Layout;

use MjmlPHP\Layout\SectionBackground;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SectionBackgroundTest extends TestCase
{
    public function testCssPreservesPartOrderAndEmptyValues(): void
    {
        self::assertSame('#fff', SectionBackground::getCss('#fff', null));
        self::assertSame('', SectionBackground::getCss(null, null));
        self::assertSame(
            "#fff url('/bg.png') left top / cover no-repeat",
            SectionBackground::getCss('#fff', ['url' => '/bg.png', 'position' => 'left top', 'size' => 'cover', 'repeat' => 'no-repeat']),
        );
        self::assertSame("url('') / ", SectionBackground::getCss('', ['url' => '', 'position' => '', 'size' => '', 'repeat' => '']));
    }

    public function testExplicitPositionsOverrideParsedAxesIncludingEmptyStrings(): void
    {
        self::assertSame(['posX' => 'left', 'posY' => 'bottom'], SectionBackground::getPosition('bottom left', null, null));
        self::assertSame(['posX' => '25%', 'posY' => 'bottom'], SectionBackground::getPosition('bottom left', '25%', null));
        self::assertSame(['posX' => '', 'posY' => '75%'], SectionBackground::getPosition('top center', '', '75%'));
        self::assertSame(['posX' => 'center', 'posY' => 'top'], SectionBackground::getPosition('left top extra', null, null));
    }

    /** @return iterable<string, array{string|null, string|null, array<string, string|null>}> */
    public static function fills(): iterable
    {
        $frame = ['origin' => '-0.25, 0.25', 'position' => '-0.25, 0.25', 'src' => '/bg.png', 'color' => '#fff', 'type' => 'frame'];
        yield 'cover' => ['cover', 'no-repeat', array_merge($frame, ['size' => '1,1', 'aspect' => 'atleast'])];
        yield 'contain' => ['contain', 'no-repeat', array_merge($frame, ['size' => '1,1', 'aspect' => 'atmost'])];
        yield 'single size' => ['20px', 'no-repeat', array_merge($frame, ['size' => '20px', 'aspect' => 'atmost'])];
        yield 'multiple sizes' => ['20px  30px', 'no-repeat', array_merge($frame, ['size' => '20px,30px'])];
        yield 'empty size' => ['', 'no-repeat', array_merge($frame, ['size' => '', 'aspect' => 'atmost'])];
        yield 'auto ignores requested position and repeat' => ['auto', 'no-repeat', ['origin' => '0.5, 0', 'position' => '0.5, 0', 'src' => '/bg.png', 'color' => '#fff', 'type' => 'tile']];
        yield 'missing size is auto' => [null, 'repeat', ['origin' => '0.5, 0', 'position' => '0.5, 0', 'src' => '/bg.png', 'color' => '#fff', 'type' => 'tile']];
        yield 'repeat positions' => ['cover', 'repeat', ['origin' => '0.25, 0.75', 'position' => '0.25, 0.75', 'src' => '/bg.png', 'color' => '#fff', 'type' => 'tile', 'size' => '1,1', 'aspect' => 'atleast']];
    }

    /** @param array<string, string|null> $expected */
    #[DataProvider('fills')]
    public function testFillAttributesPreserveValuesAndInsertionOrder(?string $size, ?string $repeat, array $expected): void
    {
        self::assertSame($expected, SectionBackground::getFillAttributes(['posX' => '25%', 'posY' => '75%'], $size, $repeat, '/bg.png', '#fff'));
    }
}
