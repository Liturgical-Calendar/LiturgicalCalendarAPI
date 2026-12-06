<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\NullClientKeyCounters;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisClientKeyCounters;
use LiturgicalCalendar\Tests\Support\CollectingLogger;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RedisClientKeyCounters::class)]
#[CoversClass(NullClientKeyCounters::class)]
final class RedisClientKeyCountersTest extends TestCase
{
    protected function setUp(): void
    {
        RedisClientKeyCounters::resetLoggedState();
    }

    public function testSiteCounterIncrementsWithinTheHour(): void
    {
        $store    = new InMemoryKeyValueStore();
        $counters = new RedisClientKeyCounters($store);
        $now      = new \DateTimeImmutable('2026-12-06 13:45:00', new \DateTimeZone('UTC'));

        $this->assertSame(1, $counters->incrementSite('inst-1', $now));
        $this->assertSame(2, $counters->incrementSite('inst-1', $now->modify('+10 minutes')));
        $this->assertSame(1, $counters->incrementSite('inst-1', $now->modify('+1 hour')));
        $this->assertSame(1, $counters->incrementSite('inst-2', $now));

        $this->assertSame(7200, $store->ttl('litcal:client-site:inst-1:2026120613'));
        $this->assertSame(7200, $store->ttl('litcal:client-site:inst-1:2026120614'));
    }

    public function testUsageFieldsAccumulate(): void
    {
        $store    = new InMemoryKeyValueStore();
        $counters = new RedisClientKeyCounters($store);
        $now      = new \DateTimeImmutable('2026-12-06 13:45:00', new \DateTimeZone('UTC'));

        $counters->addUsage('inst-1', 'key-a', $now);
        $counters->addUsage('inst-1', 'key-a', $now);
        $counters->addUsage('inst-1', 'key-b', $now);

        $this->assertSame(
            ['inst-1:key-a' => '2', 'inst-1:key-b' => '1'],
            $store->hGetAll('litcal:client-usage:2026-12-06')
        );
        $this->assertSame(259200, $store->ttl('litcal:client-usage:2026-12-06'));
    }

    public function testRedisErrorsDegradeToNull(): void
    {
        $store  = new InMemoryKeyValueStore();
        $logger = new CollectingLogger();
        $store->failAll(true);
        $counters = new RedisClientKeyCounters($store, $logger);
        $now      = new \DateTimeImmutable('2026-12-06 13:45:00', new \DateTimeZone('UTC'));

        $this->assertNull($counters->incrementSite('inst-1', $now));
        $counters->addUsage('inst-1', 'key-a', $now);
        $this->assertNull($counters->incrementSite('inst-1', $now));

        $this->assertCount(1, $logger->records(), 'logged once per process');
    }

    public function testNullCountersAreInert(): void
    {
        $counters = new NullClientKeyCounters();
        $now      = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $this->assertNull($counters->incrementSite('inst-1', $now));
        $counters->addUsage('inst-1', 'key-a', $now);
        $this->addToAssertionCount(1);
    }
}
