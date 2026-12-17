<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Usage;

use LiturgicalCalendar\Api\Services\Usage\RedisUsageCounters;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use LiturgicalCalendar\Tests\Support\CollectingLogger;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RedisUsageCounters::class)]
final class RedisUsageCountersTest extends TestCase
{
    private const ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        RedisUsageCounters::resetLoggedState();
    }

    public function testAddCountsInTheDayHashWithAThreeDayExpiry(): void
    {
        $store = new InMemoryKeyValueStore();
        ( new RedisUsageCounters($store) )->add(UsageSource::PROJECT, self::ID, 'calendar', new \DateTimeImmutable('2026-12-17 10:00:00', new \DateTimeZone('UTC')));

        self::assertSame(['project:' . self::ID . ':calendar' => '1'], $store->hGetAll('litcal:usage:2026-12-17'));
        self::assertSame(259200, $store->ttl('litcal:usage:2026-12-17'));
    }

    public function testAnonymousHasAnEmptyCredential(): void
    {
        $store = new InMemoryKeyValueStore();
        ( new RedisUsageCounters($store) )->add(UsageSource::ANONYMOUS, '', 'events', new \DateTimeImmutable('2026-12-17 10:00:00', new \DateTimeZone('UTC')));

        self::assertSame(['anonymous::events' => '1'], $store->hGetAll('litcal:usage:2026-12-17'));
    }

    public function testTheDayIsTheUtcDay(): void
    {
        $store = new InMemoryKeyValueStore();
        ( new RedisUsageCounters($store) )->add(UsageSource::PROJECT, self::ID, 'calendar', new \DateTimeImmutable('2026-12-17 23:30:00', new \DateTimeZone('-05:00')));

        self::assertSame([], $store->hGetAll('litcal:usage:2026-12-17'));
        self::assertCount(1, $store->hGetAll('litcal:usage:2026-12-18'));
    }

    public function testAStoreErrorDoesNotPropagate(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->failAll(true);

        $logger   = new CollectingLogger();
        $counters = new RedisUsageCounters($store, $logger);

        $counters->add(UsageSource::PROJECT, self::ID, 'calendar', new \DateTimeImmutable('2026-12-17'));
        $counters->add(UsageSource::PROJECT, self::ID, 'calendar', new \DateTimeImmutable('2026-12-17'));

        self::assertCount(1, $logger->records(), 'logged once per process');
    }
}
