<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The in-memory test double other ClientKeys tests rely on. It lives in phpunit_tests/Support, outside the
 * coverage source (src/), so naming it in CoversClass makes coverage runs warn and fail.
 */
#[CoversNothing]
final class InMemoryKeyValueStoreTest extends TestCase
{
    public function testExpireOnMissingKeyIsANoOp(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->expire('missing', 60);

        $this->assertFalse($store->exists('missing'));
        $this->assertNull($store->ttl('missing'));
    }

    public function testRenameOfMissingSourceReturnsFalse(): void
    {
        $this->assertFalse(( new InMemoryKeyValueStore() )->rename('a', 'b'));
    }

    public function testFailAllThrows(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->failAll(true);
        $this->expectException(KeyValueStoreException::class);
        $store->expire('a', 1);
    }

    public function testGetAndSetExSetValueAndTtlTogether(): void
    {
        $store = new InMemoryKeyValueStore();
        $this->assertNull($store->get('k'));
        $store->setEx('k', 'v', 60);
        $this->assertSame('v', $store->get('k'));
        $this->assertSame(60, $store->ttl('k'));
        $store->setEx('k', 'w', 30);
        $this->assertSame('w', $store->get('k'));
        $this->assertSame(30, $store->ttl('k'));
    }

    public function testHMGetAndSetNx(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hMSet('h', ['f' => '1', 'g' => '2']);
        $this->assertSame(['f' => '1', 'x' => null], $store->hMGet('h', ['f', 'x']));
        $this->assertTrue($store->setNx('m', '1', 60));
        $this->assertFalse($store->setNx('m', '1', 60));
        $this->assertSame(60, $store->ttl('m'));
        $this->assertTrue($store->rename('m', 'n'));
        $this->assertSame(['n'], $store->keys('n'));
    }
}
