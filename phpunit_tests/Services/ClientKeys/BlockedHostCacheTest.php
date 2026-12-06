<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Tests\Support\CollectingLogger;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlockedHostCache::class)]
final class BlockedHostCacheTest extends TestCase
{
    protected function setUp(): void
    {
        BlockedHostCache::resetLoggedState();
    }

    public function testBlockedHostCacheRebuildsWhenMissing(): void
    {
        $repo = $this->createMock(InstallationRepository::class);
        $repo->expects($this->once())->method('blockedHosts')->willReturn(['bad.example' => 'abuse']);
        $repo->expects($this->never())->method('blockReason');
        $store = new InMemoryKeyValueStore();
        $cache = new BlockedHostCache($repo, $store);

        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $this->assertNull($cache->reasonFor('good.example'));
        $this->assertSame(300, $store->ttl('litcal:client-blocked-hosts'));
        $this->assertArrayHasKey('__loaded', $store->hGetAll('litcal:client-blocked-hosts'));
    }

    public function testEmptyBlockListIsCachedToo(): void
    {
        $repo = $this->createMock(InstallationRepository::class);
        $repo->expects($this->once())->method('blockedHosts')->willReturn([]);
        $cache = new BlockedHostCache($repo, new InMemoryKeyValueStore());

        $this->assertNull($cache->reasonFor('a.example'));
        $this->assertNull($cache->reasonFor('b.example'));
    }

    public function testInvalidateDropsTheHash(): void
    {
        $repo = $this->createMock(InstallationRepository::class);
        $repo->expects($this->exactly(2))->method('blockedHosts')->willReturnOnConsecutiveCalls(['bad.example' => 'abuse'], []);
        $store = new InMemoryKeyValueStore();
        $cache = new BlockedHostCache($repo, $store);

        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $cache->invalidate();
        $this->assertFalse($store->exists('litcal:client-blocked-hosts'));
        $this->assertNull($cache->reasonFor('bad.example'));
    }

    public function testFallsBackToRepositoryWithoutRedis(): void
    {
        $repo = $this->createStub(InstallationRepository::class);
        $repo->method('blockReason')->willReturnMap([['bad.example', 'abuse'], ['good.example', null]]);
        $cache = new BlockedHostCache($repo, null);

        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $this->assertNull($cache->reasonFor('good.example'));
        $cache->invalidate();
    }

    public function testFallsBackToRepositoryOnStoreErrors(): void
    {
        $repo = $this->createStub(InstallationRepository::class);
        $repo->method('blockReason')->willReturn('abuse');
        $store = new InMemoryKeyValueStore();
        $store->failAll(true);
        $logger = new CollectingLogger();
        $cache  = new BlockedHostCache($repo, $store, $logger);

        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $cache->invalidate();
        $this->assertCount(1, $logger->records());
    }

    public function testLookupReadsOnlyTheWebsiteField(): void
    {
        $repo = $this->createStub(InstallationRepository::class);
        $repo->method('blockedHosts')->willReturn(['bad.example' => 'abuse', 'worse.example' => 'spam']);
        $store = new InMemoryKeyValueStore();
        $cache = new BlockedHostCache($repo, $store);

        $this->assertSame('abuse', $cache->reasonFor('bad.example'));
        $this->assertNull($cache->reasonFor('good.example'));
        $this->assertSame('spam', $cache->reasonFor('worse.example'));
        $this->assertNull($cache->reasonFor('__loaded'));
        $this->assertSame(0, $store->calls['hGetAll'] ?? 0);
    }

    public function testRebuildReplacesTheWholeHash(): void
    {
        $repo = $this->createMock(InstallationRepository::class);
        $repo->expects($this->once())->method('blockedHosts')->willReturn([]);
        $store = new InMemoryKeyValueStore();
        // A half-written hash with no `__loaded` marker must not survive the rebuild.
        $store->hMSet(BlockedHostCache::KEY, ['old.example' => 'stale']);
        $cache = new BlockedHostCache($repo, $store);

        $this->assertNull($cache->reasonFor('old.example'));
        $this->assertNull($cache->reasonFor('old.example'));
        $this->assertSame(300, $store->ttl(BlockedHostCache::KEY));
        $this->assertSame([BlockedHostCache::KEY], array_values(array_filter(
            $store->keys(BlockedHostCache::KEY . '*'),
            static fn (string $k): bool => $k !== BlockedHostCache::GENERATION_KEY
        )));
    }

    public function testAnInvalidationDuringTheRebuildDiscardsIt(): void
    {
        $store = new InMemoryKeyValueStore();
        $repo  = $this->createMock(InstallationRepository::class);
        $cache = new BlockedHostCache($repo, $store);
        // The admin unblocks bad.example while this request is reading the (still stale) block list.
        $calls = 0;
        $repo->expects($this->exactly(2))->method('blockedHosts')->willReturnCallback(
            static function () use ($cache, &$calls): array {
                if (++$calls > 1) {
                    return [];
                }
                $cache->invalidate();

                return ['bad.example' => 'abuse'];
            }
        );

        $cache->reasonFor('bad.example');
        $this->assertFalse($store->exists(BlockedHostCache::KEY));
        $this->assertNull($cache->reasonFor('bad.example'));
    }
}
