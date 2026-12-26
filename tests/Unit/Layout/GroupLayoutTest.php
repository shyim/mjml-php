<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Layout;

use MjmlPHP\Context\RenderContext;
use MjmlPHP\Layout\GroupLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GroupLayoutTest extends TestCase
{
    /** @return iterable<string, array{array<string, string|null>, string, string, array{className: string, width: string, unit: string}}> */
    public static function widths(): iterable
    {
        yield 'automatic thirds' => [[], '195px', '200px', ['className' => 'mj-column-per-33-333333333333', 'width' => '33.333333333333', 'unit' => '%']];
        yield 'empty is not automatic' => [['width' => ''], '-5px', '0px', ['className' => 'mj-column-px-0', 'width' => '0', 'unit' => 'px']];
        yield 'percentage width' => [['width' => '50%'], '295px', '300px', ['className' => 'mj-column-per-50', 'width' => '50', 'unit' => '%']];
        yield 'fractional pixels truncate for child and Outlook' => [['width' => '200.5px'], '195px', '200px', ['className' => 'mj-column-px-200-5', 'width' => '200.5', 'unit' => 'px']];
        yield 'zero width keeps negative inset result' => [['width' => '0px'], '-5px', '0px', ['className' => 'mj-column-px-0', 'width' => '0', 'unit' => 'px']];
        yield 'unsupported width becomes zero' => [['width' => 'auto'], '-5px', '0px', ['className' => 'mj-column-px-0', 'width' => '0', 'unit' => 'px']];
    }

    /** @param array<string, string|null> $attributes
     * @param array{className: string, width: string, unit: string} $class
     */
    #[DataProvider('widths')]
    public function testWidthsPreserveGroupSpecificParsing(array $attributes, string $child, string $outlook, array $class): void
    {
        $layout = new GroupLayout($attributes, new RenderContext(nonRawSiblings: 3), 5);

        self::assertSame($child, $layout->getChildContainerWidth());
        self::assertSame($outlook, $layout->getWidthAsPixel());
        self::assertSame($class, $layout->getWidthClass());
    }

    public function testElementWidthsPreserveOriginalConversions(): void
    {
        $layout = new GroupLayout([], new RenderContext(nonRawSiblings: 3));

        self::assertSame('200px', $layout->getElementWidth(null));
        self::assertSame('25px', $layout->getElementWidth('50%'));
        self::assertSame('100px', $layout->getElementWidth('100.9px'));
        self::assertSame('0px', $layout->getElementWidth(''));
        self::assertSame('2em', $layout->getElementWidth('2.5em'));
    }

    public function testFractionalParentAndZeroSiblingFallbackKeepDistinctArithmetic(): void
    {
        $layout = new GroupLayout([], new RenderContext(containerWidth: '599.5px'));

        self::assertSame('599px', $layout->getChildContainerWidth());
        self::assertSame('599.5px', $layout->getWidthAsPixel());
        self::assertSame('599px', $layout->getElementWidth(null));
    }

    public function testZeroContainerUsesElementPercentageDenominatorFallback(): void
    {
        $layout = new GroupLayout([], new RenderContext(containerWidth: '0px', nonRawSiblings: 2));

        self::assertSame('0px', $layout->getChildContainerWidth());
        self::assertSame('0px', $layout->getWidthAsPixel());
        self::assertSame('5000px', $layout->getElementWidth('50%'));
    }
}
