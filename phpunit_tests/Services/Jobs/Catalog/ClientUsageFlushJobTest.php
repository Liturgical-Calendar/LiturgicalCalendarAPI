<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\Jobs\Catalog\ClientUsageFlushJob;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;
use LiturgicalCalendar\Api\Services\Usage\DailyHashFlusher;
use LiturgicalCalendar\Tests\Services\Jobs\Fixtures\RecordingLogger;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClientUsageFlushJob::class)]
final class ClientUsageFlushJobTest extends TestCase
{
    public function testWithoutRedisItSaysSo(): void
    {
        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });

        ( new ClientUsageFlushJob(null) )->run($ctx);

        self::assertSame(['client-usage-flush: Redis unavailable, nothing flushed'], $said);
    }

    public function testAFailedFlushIsReportedAsUnknownNotZero(): void
    {
        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });

        $flusher = new class () extends ClientUsageFlusher {
            public function __construct()
            {
            }

            public function flush(): int
            {
                throw new \RuntimeException('first');
            }

            public function skipped(): int
            {
                return 0;
            }
        };
        $usage   = new DailyHashFlusher(
            new InMemoryKeyValueStore(),
            'litcal:usage:',
            static function (\Closure $work): void {
                $work();
            },
            static fn (string $day, string $field, int $count): bool => true
        );

        try {
            ( new ClientUsageFlushJob($flusher, $usage) )->run($ctx);
            self::fail('the first failure must be rethrown');
        } catch (\RuntimeException $e) {
            self::assertSame('first', $e->getMessage());
        }

        self::assertSame(['client-usage-flush rows=unknown skipped=0 usage_rows=0 usage_skipped=0'], $said);
    }

    public function testAFailingUsageFlusherIsUnknownWhileTheClientCountStays(): void
    {
        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });

        $flusher = new class () extends ClientUsageFlusher {
            public function __construct()
            {
            }

            public function flush(): int
            {
                return 4;
            }

            public function skipped(): int
            {
                return 1;
            }
        };
        $store   = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:2026-12-17', 'a', 1);
        $usage = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work): void {
                throw new \RuntimeException('db down');
            },
            static fn (string $day, string $field, int $count): bool => true
        );

        try {
            ( new ClientUsageFlushJob($flusher, $usage) )->run($ctx);
            self::fail('the failure must be rethrown');
        } catch (\RuntimeException $e) {
            self::assertSame('db down', $e->getMessage());
        }

        self::assertSame(['client-usage-flush rows=4 skipped=1 usage_rows=unknown usage_skipped=0'], $said);
    }
}
