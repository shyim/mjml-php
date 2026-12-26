<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Attribute;

use MjmlPHP\Attribute\AttributeMerger;
use MjmlPHP\Context\GlobalContext;
use MjmlPHP\Context\RenderContext;
use MjmlPHP\Parser\Node;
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

    public function testResolvePreservesPrecedenceAndAttributeOrder(): void
    {
        $global = new GlobalContext();
        $global->mergeDefaultAttributes('mj-all', ['color' => '#111', 'font-size' => '11px']);
        $global->mergeDefaultAttributes('mj-text', ['color' => '#222']);
        $global->mergeClasses('first', ['color' => '#333', 'css-class' => 'first', 'line-height' => '1']);
        $global->mergeClasses('second', ['color' => '#444', 'css-class' => 'second', 'font-size' => '12px']);
        $global->mergeClassesDefault('parent', [
            'mj-all' => ['color' => '#555', 'font-size' => '13px'],
            'mj-text' => ['color' => '#666', 'line-height' => '2'],
        ]);
        $node = new Node('mj-text', attributes: [
            'mj-class' => 'first second',
            'color' => '#abc',
            'font-size' => '14px',
            'data-x' => 'kept',
        ]);

        $attributes = AttributeMerger::resolve(
            $node,
            $global,
            new RenderContext(parentMjClass: 'parent'),
            'mj-text',
            ['color' => '#000', 'font-size' => '10px', 'css-class' => 'base'],
            ['color' => 'color'],
        );

        self::assertSame([
            'color' => '#aabbcc',
            'font-size' => '14px',
            'css-class' => 'base first second',
            'line-height' => '2',
            'data-x' => 'kept',
        ], $attributes);
        self::assertSame('first second', $node->attributes['mj-class']);
        self::assertSame('second', $global->getClasses()['second']['css-class']);
    }

    public function testResolveUsesAncestorDefaultsWithoutInheritingAncestorClasses(): void
    {
        $global = new GlobalContext();
        $global->mergeClasses('child', ['color' => '#111', 'css-class' => 'child']);
        $global->mergeClasses('parent', ['css-class' => 'parent']);
        $global->mergeClassesDefault('parent', [
            'mj-all' => ['color' => '#222'],
            'mj-text' => ['color' => '#333'],
        ]);
        $global->mergeClassesDefault('other', ['mj-all' => ['color' => '#444']]);

        self::assertSame([
            'color' => '#444444',
            'css-class' => 'child',
        ], AttributeMerger::resolve(
            new Node('mj-text', attributes: ['mj-class' => 'missing child']),
            $global,
            new RenderContext(parentMjClass: 'parent missing other'),
            'mj-text',
            ['color' => '#000'],
            ['color' => 'color'],
        ));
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
