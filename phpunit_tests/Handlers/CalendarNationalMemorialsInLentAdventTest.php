<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Pins the rule that memorials falling between 17 and 24 December, in the Octave of Christmas,
 * or on a weekday of Lent are reduced to commemorations (Table of Liturgical Days, no. 12; GIRM 355a)
 * for memorials that a national calendar adds or raises, as it already is for the General Roman Calendar.
 *
 * Each case goes through a different path of the national calendar:
 *
 *  1. a memorial from a national edition of the Roman Missal (St Katharine Drexel, US, 3 March);
 *  2. a memorial created by the national calendar data (Bl. Alojzije Stepinac, HR, 10 February);
 *  3. an optional memorial raised to a memorial by the national calendar data (St Peter Canisius, NL, 21 December).
 */
final class CalendarNationalMemorialsInLentAdventTest extends AbstractHandlerTestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, which hashes source data but not PHP (see CLAUDE.md),
        // so these assertions always see a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function litcalForNation(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertArrayHasKey('litcal', $decoded);
        self::assertIsArray($decoded['litcal']);

        /** @var array<int,array<string,mixed>> $litcal */
        $litcal = $decoded['litcal'];
        return $litcal;
    }

    /**
     * @param array<int,array<string,mixed>> $litcal
     * @return array<string,mixed>
     */
    private static function eventWithKey(array $litcal, string $eventKey): array
    {
        foreach ($litcal as $event) {
            if (( $event['event_key'] ?? null ) === $eventKey) {
                return $event;
            }
        }
        self::fail("No liturgical event with event_key '{$eventKey}' in the calendar.");
    }

    /**
     * @param non-empty-string $expectedDate
     * @param array<string,mixed> $event
     */
    private static function assertDateIs(string $expectedDate, array $event): void
    {
        self::assertIsString($event['date'] ?? null);
        self::assertStringStartsWith($expectedDate, $event['date']);
    }

    public function testNationalMissalMemorialOnLentenWeekdayIsReducedToCommemoration(): void
    {
        // 3 March 2026 is the Tuesday of the second week of Lent
        $event = self::eventWithKey($this->litcalForNation('US', 2026), 'StKatharineDrexel');

        self::assertDateIs('2026-03-03', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testNewNationalMemorialOnLentenWeekdayIsReducedToCommemoration(): void
    {
        // Ash Wednesday 2035 is 7 February, so 10 February is the Saturday after Ash Wednesday
        $event = self::eventWithKey($this->litcalForNation('HR', 2035), 'BlessedAlojzijeStepinac');

        self::assertDateIs('2035-02-10', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testMemorialRaisedByNationalCalendarInLateAdventIsReducedToCommemoration(): void
    {
        // 21 December 2026 is a Monday, a weekday of Advent after 17 December. It falls in the liturgical year 2027,
        // which the calendar returns by default; in the liturgical year 2026, 21 December 2025 is a Sunday.
        $event = self::eventWithKey($this->litcalForNation('NL', 2027), 'StPeterCanisius');

        self::assertDateIs('2026-12-21', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testNationalMemorialOnChristmasWeekdayBeforeEpiphanyKeepsItsRank(): void
    {
        // 4 January 2025 is a Saturday of Christmas time before Epiphany, which is not a privileged weekday
        $event = self::eventWithKey($this->litcalForNation('US', 2025), 'StElizabethSeton');

        self::assertDateIs('2025-01-04', $event);
        self::assertSame(LitGrade::MEMORIAL->value, $event['grade']);
    }
}
