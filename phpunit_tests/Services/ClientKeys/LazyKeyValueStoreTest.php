<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;
use LiturgicalCalendar\Api\Services\ClientKeys\LazyKeyValueStore;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LazyKeyValueStore::class)]
#[CoversClass(KeyValueStoreException::class)]
final class LazyKeyValueStoreTest extends TestCase
{
    private int $connects = 0;

    private function lazy(?KeyValueStore $inner): LazyKeyValueStore
    {
        return new LazyKeyValueStore(function () use ($inner): ?KeyValueStore {
            $this->connects++;

            return $inner;
        });
    }

    public function testDoesNotConnectUntilTheFirstCommand(): void
    {
        $this->lazy(new InMemoryKeyValueStore());

        $this->assertSame(0, $this->connects);
    }

    public function testConnectsOnceForManyCommands(): void
    {
        $store = $this->lazy(new InMemoryKeyValueStore());
        $store->incr('a');
        $store->hMSet('h', ['f' => 'v']);
        $this->assertSame(['f' => 'v', 'g' => null], $store->hMGet('h', ['f', 'g']));
        $this->assertTrue($store->setNx('m', '1', 60));
        $this->assertFalse($store->setNx('m', '1', 60));

        $this->assertSame(1, $this->connects);
    }

    public function testAFailedConnectIsAttemptedOncePerRequest(): void
    {
        $store = $this->lazy(null);
        foreach (['incr', 'exists'] as $method) {
            try {
                $store->$method('a');
                $this->fail('Expected KeyValueStoreException');
            } catch (KeyValueStoreException $e) {
                $this->assertTrue($e->isConnectionFailure());
            }
        }

        $this->assertSame(1, $this->connects);
    }

    public function testALostConnectionIsNotUsedAgain(): void
    {
        $inner = $this->createMock(KeyValueStore::class);
        $inner->expects($this->once())->method('incr')
            ->willThrowException(KeyValueStoreException::connectionFailure('gone'));
        $store = $this->lazy($inner);

        foreach ([1, 2] as $_) {
            try {
                $store->incr('a');
                $this->fail('Expected KeyValueStoreException');
            } catch (KeyValueStoreException) {
            }
        }
        $this->assertSame(1, $this->connects);
    }

    public function testAnErrorReplyDoesNotDisableTheStore(): void
    {
        $inner = $this->createMock(KeyValueStore::class);
        $inner->expects($this->exactly(2))->method('incr')
            ->willReturnOnConsecutiveCalls($this->throwException(new KeyValueStoreException('WRONGTYPE')), 7);
        $store = $this->lazy($inner);

        try {
            $store->incr('a');
            $this->fail('Expected KeyValueStoreException');
        } catch (KeyValueStoreException $e) {
            $this->assertFalse($e->isConnectionFailure());
        }
        $this->assertSame(7, $store->incr('a'));
    }
}
