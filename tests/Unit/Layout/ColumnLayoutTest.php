<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Layout;

use MjmlPHP\Context\RenderContext;
use MjmlPHP\Layout\ColumnLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColumnLayoutTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string|null>, RenderContext, int|float, string, string, string, string, string}>
     */
    public static function dimensionsProvider(): iterable
    {
        yield 'automatic thirds retain full precision' => [
            [], new RenderContext(nonRawSiblings: 3), 0,
            '200px', '200px', 'mj-column-per-33-333333333333336', '33.333333333333336', '100%',
        ];
        yield 'horizontal insets reduce only child width' => [
            [], new RenderContext(nonRawSiblings: 2), 20,
            '280px', '300px', 'mj-column-per-50', '50', '100%',
        ];
        yield 'percent width and content insets' => [
            ['width' => '50%', 'mobileWidth' => 'mobileWidth'], new RenderContext(nonRawSiblings: 2), 20,
            '280px', '300px', 'mj-column-per-50', '50', '50%',
        ];
        yield 'fractional pixel widths round only for Outlook and classes' => [
            ['width' => '100.5px', 'mobileWidth' => 'mobileWidth'], new RenderContext(nonRawSiblings: 2), 0,
            '100.5px', '101px', 'mj-column-px-101', '101', '16.75%',
        ];
        yield 'fractional insets' => [
            ['width' => '100.5px'], new RenderContext(), 20.5,
            '80px', '101px', 'mj-column-px-101', '101', '100%',
        ];
        yield 'zero siblings fall back to a single column' => [
            ['mobileWidth' => 'mobileWidth'], new RenderContext(), 0,
            '600px', '600px', 'mj-column-per-100', '100', '100%',
        ];
        yield 'groups use integer automatic mobile widths' => [
            ['mobileWidth' => 'mobileWidth'], new RenderContext(nonRawSiblings: 3, isInGroup: true), 0,
            '200px', '200px', 'mj-column-per-33-333333333333336', '33.333333333333336', '33%',
        ];
        yield 'empty explicit width retains the mobile fallback distinction' => [
            ['width' => '', 'mobileWidth' => 'mobileWidth'], new RenderContext(nonRawSiblings: 2), 0,
            '300px', '300px', 'mj-column-per-50', '50', '0%',
        ];
        yield 'zero pixel width' => [
            ['width' => '0px', 'mobileWidth' => 'mobileWidth'], new RenderContext(nonRawSiblings: 2), 0,
            '0px', '0px', 'mj-column-px-0', '0', '0%',
        ];
        yield 'mobile opt-in requires the literal attribute value' => [
            ['width' => '50%', 'mobileWidth' => 'true'], new RenderContext(nonRawSiblings: 2), 0,
            '300px', '300px', 'mj-column-per-50', '50', '100%',
        ];
    }

    /** @param array<string, string|null> $attributes */
    #[DataProvider('dimensionsProvider')]
    public function testDimensionsPreserveNumericSemantics(
        array $attributes,
        RenderContext $context,
        int|float $insets,
        string $childWidth,
        string $outlookWidth,
        string $className,
        string $classWidth,
        string $mobileWidth,
    ): void {
        $layout = new ColumnLayout($attributes, $context, $insets);

        self::assertSame($childWidth, $layout->getChildContainerWidth());
        self::assertSame($outlookWidth, $layout->getWidthAsPixel());
        self::assertSame([
            'className' => $className,
            'width' => $classWidth,
            'unit' => str_contains($className, '-per-') ? '%' : 'px',
        ], $layout->getWidthClass());
        self::assertSame($mobileWidth, $layout->getMobileWidth());
    }

    /** @return iterable<string, array{string, int, bool, int, string, string}> */
    public static function oddGutterProvider(): iterable
    {
        $positions = [
            ['ltr', 0, 198, '0px 3px 0px 0px', '0% 0% 0.416667% 0%'],
            ['ltr', 1, 197, '0px 3px 0px 2px', '0.416667% 0% 0.416667% 0%'],
            ['ltr', 2, 197, '0px 0px 0px 2px', '0.416667% 0% 0% 0%'],
            ['rtl', 0, 198, '0px 0px 0px 3px', '0% 0% 0.416667% 0%'],
            ['rtl', 1, 197, '0px 2px 0px 3px', '0.416667% 0% 0.416667% 0%'],
            ['rtl', 2, 197, '0px 2px 0px 0px', '0.416667% 0% 0% 0%'],
        ];
        foreach ($positions as [$direction, $index, $width, $desktopPadding, $mobilePadding]) {
            foreach ([false, true] as $group) {
                yield $direction . '-' . $index . '-' . (int) $group => [
                    $direction, $index, $group, $width, $desktopPadding, $mobilePadding,
                ];
            }
        }
    }

    #[DataProvider('oddGutterProvider')]
    public function testOddGuttersPreservePixelDistributionAndPadding(
        string $direction,
        int $index,
        bool $group,
        int $width,
        string $desktopPadding,
        string $mobilePadding,
    ): void {
        $layout = new ColumnLayout(
            ['width' => '200.5px', 'mobileWidth' => 'mobileWidth'],
            new RenderContext(
                first: $index === 0,
                last: $index === 2,
                index: $index,
                sibling: 3,
                nonRawSiblings: 3,
                gutter: '5px',
                direction: $direction,
                isInGroup: $group,
            ),
        );

        self::assertSame('200.5px', $layout->getChildContainerWidth());
        self::assertSame('201px', $layout->getWidthAsPixel());
        self::assertSame([
            'className' => 'mj-column-px-' . $width,
            'width' => (string) $width,
            'unit' => 'px',
        ], $layout->getWidthClass());
        self::assertSame(
            'mj-column-gutter-3-' . ($index + 1) . '-px-5' . ($direction === 'rtl' ? '-rtl' : ''),
            $layout->getDesktopGutterClassName(),
        );
        self::assertSame($desktopPadding, $layout->getDesktopPadding());
        self::assertSame(['padding' => $desktopPadding], $layout->getOutlookGutterStyles());
        self::assertSame(['padding' => $group ? $desktopPadding : $mobilePadding], $layout->getMobileGutterStyles());
        self::assertSame($group ? ($width === 198 ? '33%' : '32.833333%') : '33.416667%', $layout->getMobileWidth());
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function gutterPresenceProvider(): iterable
    {
        yield 'absent' => [null, false];
        yield 'empty' => ['', false];
        yield 'zero is still present' => ['0px', true];
    }

    #[DataProvider('gutterPresenceProvider')]
    public function testGutterPresencePreservesStyleShape(?string $gutter, bool $present): void
    {
        $layout = new ColumnLayout([], new RenderContext(gutter: $gutter));

        self::assertSame($present, $layout->hasColumnGutter());
        self::assertSame($present ? ['padding' => '0% 0% 0% 0%'] : [], $layout->getMobileGutterStyles());
        self::assertSame($present ? ['padding' => '0px 0px 0px 0px'] : [], $layout->getOutlookGutterStyles());
    }

    public function testPixelGuttersConvertToPercentageWidthsWithoutEarlyRounding(): void
    {
        $layout = new ColumnLayout(
            ['width' => '50%', 'mobileWidth' => 'mobileWidth'],
            new RenderContext(first: true, sibling: 2, nonRawSiblings: 2, gutter: '5px', isInGroup: true),
        );

        self::assertSame([
            'className' => 'mj-column-per-49-583333',
            'width' => '49.583333',
            'unit' => '%',
        ], $layout->getWidthClass());
        self::assertSame('mj-column-gutter-2-1-per-0-833333', $layout->getDesktopGutterClassName());
        self::assertSame('0% 0.416667% 0% 0%', $layout->getDesktopPadding());
        self::assertSame('49.583333%', $layout->getMobileWidth());
        self::assertSame('300px', $layout->getWidthAsPixel());
    }

    public function testPercentageGuttersConvertToPixelPaddingAndClassTokens(): void
    {
        $layout = new ColumnLayout(
            ['width' => '300px'],
            new RenderContext(containerWidth: '640.5px', first: true, sibling: 2, gutter: '2.5%'),
        );

        self::assertSame([
            'className' => 'mj-column-px-292',
            'width' => '292',
            'unit' => 'px',
        ], $layout->getWidthClass());
        self::assertSame('mj-column-gutter-2-1-px-16', $layout->getDesktopGutterClassName());
        self::assertSame('0px 8px 0px 0px', $layout->getDesktopPadding());
    }

    public function testOversizedGuttersClampDesktopWidthWithoutChangingOutlookWidth(): void
    {
        $layout = new ColumnLayout(
            ['width' => '100.5px', 'mobileWidth' => 'mobileWidth'],
            new RenderContext(sibling: 3, gutter: '1000px', isInGroup: true),
        );

        self::assertSame([
            'className' => 'mj-column-px-0',
            'width' => '0',
            'unit' => 'px',
        ], $layout->getWidthClass());
        self::assertSame('101px', $layout->getWidthAsPixel());
        self::assertSame('0%', $layout->getMobileWidth());
    }
}
