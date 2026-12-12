<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;

/**
 * Pins three rank rules of the General Roman Calendar that the engine used to miss:
 *
 *  1. The decree of 3 June 2016 raising St Mary Magdalene to a Feast is a grade-raising
 *     `setProperty` decree, which was never applied because decrees are filtered by their
 *     target grade and only memorial grades were applied.
 *  2. Thursday, Friday and Saturday after Ash Wednesday are Lenten weekdays, so memorials
 *     falling on them are reduced to commemorations (UNLY 14 and 16).
 *  3. Optional memorials created by decree (e.g. St Gregory of Narek, 27 Feb) are reduced
 *     to commemorations on Lenten weekdays, like those of the Missal.
 */
final class CalendarDecreeAndLentRankTest extends AbstractHandlerTestCase
{
    /**
     * @return array<int,array<string,mixed>>
     */
    private function litcalForYear(int $year): array
    {
        $handler = new CalendarHandler([(string) $year]);
        $handler->setAllowedReturnTypes([
            ReturnTypeParam::JSON,
            ReturnTypeParam::YAML,
            ReturnTypeParam::XML,
            ReturnTypeParam::ICS,
        ]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/{$year}", ['Accept' => 'application/json', 'Accept-Language' => 'en'])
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
    private function eventWithKey(array $litcal, string $eventKey): array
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

    public function testStMaryMagdaleneIsAFeastSince2016(): void
    {
        $event = $this->eventWithKey($this->litcalForYear(2026), 'StMaryMagdalene');

        self::assertDateIs('2026-07-22', $event);
        self::assertSame(LitGrade::FEAST->value, $event['grade']);
    }

    public function testStMaryMagdaleneIsAMemorialBefore2016(): void
    {
        $event = $this->eventWithKey($this->litcalForYear(2015), 'StMaryMagdalene');

        self::assertSame(LitGrade::MEMORIAL->value, $event['grade']);
    }

    public function testMemorialOnThursdayAfterAshWednesdayIsReducedToCommemoration(): void
    {
        // Ash Wednesday 2030 is 6 March
        $event = $this->eventWithKey($this->litcalForYear(2030), 'StsPerpetuaFelicity');

        self::assertDateIs('2030-03-07', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testOptionalMemorialOnSaturdayAfterAshWednesdayIsReducedToCommemoration(): void
    {
        // Ash Wednesday 2026 is 18 February
        $event = $this->eventWithKey($this->litcalForYear(2026), 'StPeterDamian');

        self::assertDateIs('2026-02-21', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testDecreedOptionalMemorialOnLentenWeekdayIsReducedToCommemoration(): void
    {
        $event = $this->eventWithKey($this->litcalForYear(2026), 'StGregoryNarek');

        self::assertDateIs('2026-02-27', $event);
        self::assertSame(LitGrade::COMMEMORATION->value, $event['grade']);
    }

    public function testDaysAfterAshWednesdayCarryLentenWeekdayReadings(): void
    {
        $event = $this->eventWithKey($this->litcalForYear(2026), 'ThursdayAfterAshWednesday');

        self::assertArrayHasKey('readings', $event);
        self::assertIsArray($event['readings']);
        self::assertSame('Deuteronomy 30:15-20', $event['readings']['first_reading'] ?? null);
    }
}
