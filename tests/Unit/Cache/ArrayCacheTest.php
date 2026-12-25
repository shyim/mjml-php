<?php

declare(strict_types=1);

namespace MjmlPHP\Tests\Unit\Cache;

use MjmlPHP\Cache\ArrayCache;
use MjmlPHP\Parser\Node;
use PHPUnit\Framework\TestCase;

final class ArrayCacheTest extends TestCase
{
    public function testMissesAndHitsAreTracked(): void
    {
        $cache = new ArrayCache();
        $node = new Node('mjml');

        self::assertNull($cache->get('missing'));
        self::assertSame(0, $cache->getHits());
        self::assertSame(1, $cache->getMisses());

        $cache->set('key', $node);

        self::assertSame($node, $cache->get('key'));
        self::assertSame(1, $cache->getHits());
        self::assertSame(1, $cache->getMisses());
    }

    public function testGetRefreshesRecencyForEviction(): void
    {
        $cache = new ArrayCache(2);
        $a = new Node('a');
        $b = new Node('b');
        $c = new Node('c');

        $cache->set('a', $a);
        $cache->set('b', $b);

        // Touch "a" so "b" becomes the oldest entry.
        self::assertSame($a, $cache->get('a'));

        $cache->set('c', $c);

        self::assertNull($cache->get('b'));
        self::assertSame($a, $cache->get('a'));
        self::assertSame($c, $cache->get('c'));
    }

    public function testUpdatingExistingKeyKeepsCapacityAndRefreshesRecency(): void
    {
        $cache = new ArrayCache(2);
        $oldA = new Node('a');
        $newA = new Node('a', ['updated' => '1']);
        $b = new Node('b');
        $c = new Node('c');

        $cache->set('a', $oldA);
        $cache->set('b', $b);
        $cache->set('a', $newA);

        // Updating "a" must not grow the cache and must make it most recent,
        // so adding "c" evicts "b" rather than "a".
        $cache->set('c', $c);

        self::assertNull($cache->get('b'));
        self::assertSame($newA, $cache->get('a'));
        self::assertSame($c, $cache->get('c'));
    }

    public function testMaxItemsMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ArrayCache(0);
    }

    public function testHashKeyIsDeterministicAndSensitiveToInput(): void
    {
        self::assertSame(ArrayCache::hashKey('a'), ArrayCache::hashKey('a'));
        self::assertNotSame(ArrayCache::hashKey('a'), ArrayCache::hashKey('b'));
    }
}
