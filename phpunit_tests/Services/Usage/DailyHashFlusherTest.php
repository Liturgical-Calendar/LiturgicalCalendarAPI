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
}
