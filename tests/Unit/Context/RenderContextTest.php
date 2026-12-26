<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Context;

use MjmlPHP\Context\RenderContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RenderContextTest extends TestCase
{
    /** @return iterable<string, array{int, int, bool, bool}> */
    public static function positions(): iterable
    {
        yield 'only child' => [0, 1, true, true];
        yield 'first child' => [0, 3, true, false];
        yield 'middle child' => [1, 3, false, false];
        yield 'last child' => [2, 3, false, true];
        yield 'index includes skipped siblings' => [3, 5, false, false];
    }

    #[DataProvider('positions')]
    public function testChildPositionReplacesParentPosition(int $index, int $siblings, bool $first, bool $last): void
    {
        $parent = new RenderContext(first: true, last: true, index: 7, sibling: 8, nonRawSiblings: 6);
        $child = $parent->forChild($index, $siblings, 2, 'child-class');

        self::assertSame($index, $child->index);
        self::assertSame($siblings, $child->sibling);
        self::assertSame(2, $child->nonRawSiblings);
        self::assertSame($first, $child->first);
        self::assertSame($last, $child->last);
        self::assertSame(7, $parent->index);
    }

    public function testChildInheritsLayoutWithoutMutatingParent(): void
    {
        $parent = new RenderContext(
            containerWidth: '599.5px',
            sectionGap: '7px',
            columnGap: 2.5,
            gutter: '3%',
            direction: 'rtl',
            isInGroup: true,
            parentMjClass: 'ancestor',
        );
        $child = $parent->forChild(1, 3, 2, 'ancestor current');

        self::assertSame('599.5px', $child->containerWidth);
        self::assertSame('7px', $child->sectionGap);
        self::assertSame(2.5, $child->columnGap);
        self::assertSame('3%', $child->gutter);
        self::assertSame('rtl', $child->direction);
        self::assertTrue($child->isInGroup);
        self::assertSame('ancestor current', $child->parentMjClass);
        self::assertSame('ancestor', $parent->parentMjClass);
        self::assertNotSame($parent, $child);
    }
}
