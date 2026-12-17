<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real Redis; skipped when ext-redis or the server is unavailable.
 */
#[CoversClass(RedisKeyValueStore::class)]
final class RedisKeyValueStoreTest extends TestCase
{
    private RedisKeyValueStore $store;

    private string $prefix;

    protected function setUp(): void
    {
        $store = RedisKeyValueStore::fromEnv();
        if ($store === null) {
            $this->markTestSkipped('ext-redis or a reachable Redis server is not available.');
        }
        $this->store  = $store;
        $this->prefix = 'litcal:test-kvs:' . bin2hex(random_bytes(4)) . ':';
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $this->store->del(...$this->store->keys($this->prefix . '*'));
        }
    }

    public function testCountersAndHashes(): void
    {
        $k = $this->prefix . 'c';
        $this->assertSame(1, $this->store->incr($k));
        $this->assertSame(2, $this->store->incr($k));
        $this->store->expire($k, 60);

        $h = $this->prefix . 'h';
        $this->assertSame([], $this->store->hGetAll($h));
        $this->assertSame(3, $this->store->hIncrBy($h, 'f', 3));
        $this->store->hMSet($h, ['g' => 'x']);
        // HGETALL does not promise field order: compare the fields sorted by name.
        $all = $this->store->hGetAll($h);
        ksort($all);
        $this->assertSame(['f' => '3', 'g' => 'x'], $all);
    }

    public function testExistsDelRenameKeys(): void
    {
        $a = $this->prefix . 'a';
        $b = $this->prefix . 'b';
        $this->assertFalse($this->store->exists($a));
        $this->assertFalse($this->store->rename($a, $b));
        $this->store->incr($a);
        $this->assertTrue($this->store->exists($a));
        $this->assertTrue($this->store->rename($a, $b));
        $this->assertSame([$b], $this->store->keys($this->prefix . '*'));
        $this->store->del($b);
        $this->assertFalse($this->store->exists($b));
    }

    public function testExpireOnMissingKeyIsANoOp(): void
    {
        $k = $this->prefix . 'missing';
        $this->store->expire($k, 60);
        $this->assertFalse($this->store->exists($k));
    }

    public function testRenameOfMissingSourceReturnsFalse(): void
    {
        $this->assertFalse($this->store->rename($this->prefix . 'nope', $this->prefix . 'dest'));
        $this->assertFalse($this->store->exists($this->prefix . 'dest'));
    }

    public function testHMGetReturnsOnlyTheNamedFields(): void
    {
        $h = $this->prefix . 'h';
        $this->assertSame(['f' => null], $this->store->hMGet($h, ['f']));
        $this->store->hMSet($h, ['f' => '1', 'g' => '2']);
        $this->assertSame(['f' => '1', 'x' => null], $this->store->hMGet($h, ['f', 'x']));
    }

    public function testGetAndSetExSetValueAndExpiry(): void
    {
        $k = $this->prefix . 'v';
        $this->assertNull($this->store->get($k));
        $this->store->setEx($k, 'abc', 60);
        $this->assertSame('abc', $this->store->get($k));
        $this->store->setEx($k, 'def', 60);
        $this->assertSame('def', $this->store->get($k));
    }

    public function testSetNxSetsOnlyOnce(): void
    {
        $k = $this->prefix . 'm';
        $this->assertTrue($this->store->setNx($k, '1', 60));
        $this->assertFalse($this->store->setNx($k, '1', 60));
        $this->assertTrue($this->store->exists($k));
    }
}
