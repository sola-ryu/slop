<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Cache;
use Slop\FileCache;

class CacheTest extends TestCase
{
    public function testArraySetGetHasDelete(): void
    {
        $cache = new Cache();

        $this->assertNull($cache->get('x'));
        $cache->set('x', 1);
        $this->assertSame(1, $cache->get('x'));
        $this->assertTrue($cache->has('x'));

        $cache->delete('x');
        $this->assertFalse($cache->has('x'));
        $this->assertSame('fallback', $cache->get('x', 'fallback'));
    }

    public function testTtlExpiry(): void
    {
        $cache = new Cache();
        $cache->set('x', 'v', -1); // expires in the past

        $this->assertFalse($cache->has('x'));
        $this->assertNull($cache->get('x'));
    }

    public function testRememberComputesOnlyOnce(): void
    {
        $cache = new Cache();
        $calls = 0;
        $fn = function () use (&$calls) {
            $calls++;
            return 'computed';
        };

        $this->assertSame('computed', $cache->remember('k', 60, $fn));
        $this->assertSame('computed', $cache->remember('k', 60, $fn));
        $this->assertSame(1, $calls);
    }

    public function testRememberTreatsNullAsCachedValue(): void
    {
        $cache = new Cache();
        $calls = 0;
        $fn = function () use (&$calls) {
            $calls++;
            return null;
        };

        $cache->remember('k', 60, $fn);
        $cache->remember('k', 60, $fn);

        $this->assertSame(1, $calls, 'null is a cached value, not a miss');
        $this->assertTrue($cache->has('k'));
    }

    public function testFileCacheRoundTrip(): void
    {
        $dir = sys_get_temp_dir() . '/slop-cache-test-' . uniqid();

        try {
            $cache = new FileCache($dir);
            $cache->set('user', ['name' => 'alan', 'tags' => ['a', 'b']], 60);

            $this->assertSame(['name' => 'alan', 'tags' => ['a', 'b']], $cache->get('user'));
            $this->assertTrue($cache->has('user'));

            // remember() works through the file store too.
            $this->assertSame('computed', $cache->remember('slow', 60, fn () => 'computed'));

            $cache->delete('user');
            $this->assertFalse($cache->has('user'));
            $this->assertNull($cache->get('user'));
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    public function testFileCacheTtlExpiry(): void
    {
        $dir = sys_get_temp_dir() . '/slop-cache-test-' . uniqid();

        try {
            $cache = new FileCache($dir);
            $cache->set('x', 'v', -1);

            $this->assertFalse($cache->has('x'));
            $this->assertNull($cache->get('x'));
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    public function testFileCacheCreatesDirectory(): void
    {
        $dir = sys_get_temp_dir() . '/slop-cache-test-' . uniqid() . '/nested';

        try {
            $cache = new FileCache($dir);
            $cache->set('k', 'v');
            $this->assertSame('v', $cache->get('k'));
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
            rmdir(dirname($dir));
        }
    }
}
