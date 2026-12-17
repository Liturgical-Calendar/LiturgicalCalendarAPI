<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Usage;

use LiturgicalCalendar\Api\Services\Usage\DailyHashFlusher;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DailyHashFlusher::class)]
final class DailyHashFlusherTest extends TestCase
{
    public function testTwoPrefixesDoNotTouchEachOther(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:2026-12-17', 'a', 2);
        $store->hIncrBy('litcal:client-usage:2026-12-17', 'b', 7);

        $written = [];
        $flusher = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work): void {
                $work();
            },
            static function (string $day, string $field, int $count) use (&$written): bool {
                $written[] = [$day, $field, $count];

                return true;
            }
        );

        self::assertSame(1, $flusher->flush());
        self::assertSame([['2026-12-17', 'a', 2]], $written);
        self::assertSame(['b' => '7'], $store->hGetAll('litcal:client-usage:2026-12-17'));
        self::assertSame([], $store->hGetAll('litcal:usage:2026-12-17'));
    }

    public function testRefusedFieldsAreSkippedAndCounted(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:2026-12-17', 'good', 1);
        $store->hIncrBy('litcal:usage:2026-12-17', 'bad', 1);

        $flusher = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work): void {
                $work();
            },
            static fn (string $day, string $field, int $count): bool => $field === 'good'
        );

        self::assertSame(1, $flusher->flush());
        self::assertSame(1, $flusher->skipped());
    }

    public function testAHashOwnedByAnotherRunIsNotFlushedTwice(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:flushing:2026-12-16:abc', 'a', 5);
        // Another run holds the lease on that flushing hash.
        $store->setNx('litcal:usage:lock:2026-12-16:abc', '1', 900);

        $written = [];
        $flusher = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work): void {
                $work();
            },
            static function (string $day, string $field, int $count) use (&$written): bool {
                $written[] = [$day, $field, $count];

                return true;
            }
        );

        self::assertSame(0, $flusher->flush());
        self::assertSame([], $written);
        self::assertSame(['a' => '5'], $store->hGetAll('litcal:usage:flushing:2026-12-16:abc'), 'the owner still has its hash');
    }

    public function testAnAbandonedHashIsRecoveredOnceAndItsLockReleased(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:flushing:2026-12-16:abc', 'a', 5);

        $written = [];
        $flusher = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work): void {
                $work();
            },
            static function (string $day, string $field, int $count) use (&$written): bool {
                $written[] = [$day, $field, $count];

                return true;
            }
        );

        self::assertSame(1, $flusher->flush());
        self::assertSame(0, $flusher->flush(), 'a second run finds nothing left to add');
        self::assertSame([['2026-12-16', 'a', 5]], $written);
        self::assertFalse($store->exists('litcal:usage:lock:2026-12-16:abc'));
    }

    public function testAFailedFlushReleasesItsLockSoTheNextRunRetries(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:2026-12-17', 'a', 3);

        $fail    = true;
        $flusher = new DailyHashFlusher(
            $store,
            'litcal:usage:',
            static function (\Closure $work) use (&$fail): void {
                if ($fail) {
                    throw new \RuntimeException('db down');
                }
                $work();
            },
            static fn (string $day, string $field, int $count): bool => true
        );

        try {
            $flusher->flush();
            self::fail('expected the failure to be rethrown');
        } catch (\RuntimeException) {
        }
        $fail = false;

        self::assertSame(1, $flusher->flush());
    }
}
