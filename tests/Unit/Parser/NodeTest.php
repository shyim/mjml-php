<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Parser;

use MjmlPHP\Parser\Node;
use PHPUnit\Framework\TestCase;

final class NodeTest extends TestCase
{
    public function testCloneTreeDeepCopiesNodesAndRebindsParents(): void
    {
        $root = new Node('mjml', ['lang' => 'en']);
        $section = new Node('mj-section', ['css-class' => 'hero'], parent: $root);
        $text = new Node('mj-text', [], content: 'Hello', parent: $section);
        $section->children[] = $text;
        $root->children[] = $section;

        $copy = $root->cloneTree();

        self::assertNotSame($root, $copy);
        self::assertSame('mjml', $copy->tagName);
        self::assertSame(['lang' => 'en'], $copy->attributes);
        self::assertNotSame($section, $copy->children[0]);
        self::assertSame($copy, $copy->children[0]->parent);
        self::assertSame('Hello', $copy->children[0]->children[0]->content);
        self::assertNotSame($text, $copy->children[0]->children[0]);
        self::assertSame($copy->children[0], $copy->children[0]->children[0]->parent);

        $copy->attributes['lang'] = 'de';
        $copy->children[0]->attributes['css-class'] = 'changed';
        $copy->children[0]->children[0]->content = 'Changed';

        self::assertSame('en', $root->attributes['lang']);
        self::assertSame('hero', $section->attributes['css-class']);
        self::assertSame('Hello', $text->content);
        self::assertSame($root, $section->parent);
    }

    public function testFindHelpersOnlyMatchDirectChildren(): void
    {
        $root = new Node('mjml');
        $head = new Node('mj-head', [], parent: $root);
        $body = new Node('mj-body', [], parent: $root);
        $bodySection = new Node('mj-section', [], parent: $body);
        $body->children[] = $bodySection;
        $root->children = [$head, $body];

        self::assertSame($body, $root->findFirstByTag('mj-body'));
        self::assertNull($root->findFirstByTag('mj-section'));
        self::assertSame([$head], $root->findByTag('mj-head'));
        self::assertSame([$body], $root->findByTag('mj-body'));
        self::assertSame([], $root->findByTag('mj-section'));
    }
}
