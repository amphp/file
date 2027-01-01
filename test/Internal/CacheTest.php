<?php declare(strict_types=1);

namespace Amp\File\Test\Internal;

use Amp\File\Internal\Cache;
use PHPUnit\Framework\TestCase;

final class CacheTest extends TestCase
{
    public function testEvictionRemovesTheTimeoutOfTheOldestEntry(): void
    {
        $cache = new Cache(maxSize: 2);
        $cache->set('a', [1], 60);
        $cache->set('b', [2], 60);
        $cache->set('c', [3], 60);

        self::assertNull($cache->get('a'));
        $state = (new \ReflectionProperty(Cache::class, 'sharedState'))->getValue($cache);
        self::assertSame(['b', 'c'], \array_keys($state->cacheTimeouts));
    }

    public function testEvictionPreservesNumericFileNames(): void
    {
        $cache = new Cache(maxSize: 2);
        $cache->set('1', [1]);
        $cache->set('7', [7]);
        $cache->set('8', [8]);

        self::assertNull($cache->get('1'));
        self::assertSame([7], $cache->get('7'));
        self::assertSame([8], $cache->get('8'));
    }
}
