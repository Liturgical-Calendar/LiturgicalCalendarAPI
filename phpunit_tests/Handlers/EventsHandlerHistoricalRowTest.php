<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Models\LitCalItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * In the events catalog, a national row that has ended is history: it yields to what an edition or a region gives,
 * unless an earlier row of the same calendar gave the celebration (#1331).
 */
#[CoversClass(EventsHandler::class)]
final class EventsHandlerHistoricalRowTest extends TestCase
{
    public function testARowThatHasEndedYieldsToTheCatalog(): void
    {
        self::assertTrue(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(1988, 1999), 2026, true, false));
    }

    public function testARowWhoseEndIsStillAheadDoesNotYield(): void
    {
        self::assertFalse(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(2020, 2030), 2026, true, false));
    }

    public function testARowEndingThisYearHasEnded(): void
    {
        // until_year is exclusive
        self::assertTrue(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(2020, 2026), 2026, true, false));
    }

    public function testARowWithoutAnEndDoesNotYield(): void
    {
        self::assertFalse(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(1972, null), 2026, true, false));
    }

    public function testARowOfACelebrationTheCatalogLacksDoesNotYield(): void
    {
        self::assertFalse(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(1988, 1999), 2026, false, false));
    }

    public function testARowAfterAnEarlierRowOfTheSameCalendarDoesNotYield(): void
    {
        self::assertFalse(EventsHandler::rowYieldsToTheCatalog(self::gradeRow(1988, 1999), 2026, true, true));
    }

    private static function gradeRow(int $since, ?int $until): LitCalItem
    {
        $metadata = ['action' => 'setProperty', 'property' => 'grade', 'since_year' => $since];
        if (null !== $until) {
            $metadata['until_year'] = $until;
        }
        /** @phpstan-ignore argument.type */
        return LitCalItem::fromArray(['liturgical_event' => ['event_key' => 'StPeterClaver', 'grade' => 4], 'metadata' => $metadata]);
    }
}
