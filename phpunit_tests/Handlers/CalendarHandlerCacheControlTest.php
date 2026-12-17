<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use PHPUnit\Framework\TestCase;

final class CalendarHandlerCacheControlTest extends TestCase
{
    private static function at(string $when): \DateTimeImmutable
    {
        return new \DateTimeImmutable($when, new \DateTimeZone('Europe/Vatican'));
    }

    public function testAnExplicitYearKeepsADay(): void
    {
        self::assertSame('private, max-age=86400', CalendarHandler::cacheControl(true, self::at('2026-12-31 23:00:00')));
    }

    public function testWithoutAYearFreshnessStopsAtTheNextNewYear(): void
    {
        self::assertSame('private, max-age=3600', CalendarHandler::cacheControl(false, self::at('2026-12-31 23:00:00')));
    }

    public function testWithoutAYearAMidYearRequestKeepsADay(): void
    {
        self::assertSame('private, max-age=86400', CalendarHandler::cacheControl(false, self::at('2026-06-15 12:00:00')));
    }

    public function testWithoutAYearTheLastSecondOfTheYearHasOneSecondLeft(): void
    {
        self::assertSame('private, max-age=1', CalendarHandler::cacheControl(false, self::at('2026-12-31 23:59:59')));
    }
}
