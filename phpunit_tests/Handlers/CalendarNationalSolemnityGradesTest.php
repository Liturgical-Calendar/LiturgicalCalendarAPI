<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins two celebrations that national calendars keep as Solemnities and that our data recorded as Feasts (#1155).
 *
 * - Croatia: the `makePatron` row of St Joseph sets the grade as well as the name, so a lower grade there
 *   lowered the Solemnity of the General Roman Calendar.
 * - Canada: the Dedication of Consecrated Churches whose date of consecration is unknown is a Solemnity in the
 *   Liturgical Calendar Proper to the Dioceses of Canada (27 January 2016, Prot. N. 32/16). It was on 22 October
 *   until a decree of 1 April 2025 (Prot. N. 223/25) moved it to 25 October.
 */
final class CalendarNationalSolemnityGradesTest extends AbstractHandlerTestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache, so these assertions always see a freshly computed calendar.
        $this->savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /**
     * @return array<string,array<string,mixed>> The liturgical events of the calendar, by event_key.
     */
    private function eventsForNation(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    public function testStJosephIsASolemnityInCroatia(): void
    {
        $events = $this->eventsForNation('HR', 2026);

        self::assertSame(LitGrade::SOLEMNITY->value, $events['StJoseph']['grade']);
        self::assertSame('2026-03-19T00:00:00+00:00', $events['StJoseph']['date']);
        self::assertArrayHasKey('StJoseph_vigil', $events);
    }

    #[DataProvider('dedicationDates')]
    public function testDedicationOfChurchesWhoseDateIsUnknownIsASolemnityInCanada(int $year, string $date): void
    {
        $events = $this->eventsForNation('CA', $year);

        self::assertSame(LitGrade::SOLEMNITY->value, $events['DedicationUnknown']['grade']);
        self::assertSame("{$date}T00:00:00+00:00", $events['DedicationUnknown']['date']);
        self::assertArrayHasKey('DedicationUnknown_vigil', $events);
    }

    /**
     * @return array<string,array{int,string}>
     */
    public static function dedicationDates(): array
    {
        return [
            'first year of the calendar of 2016' => [2016, '2016-10-22'],
            'last year on 22 October'            => [2024, '2024-10-22'],
            'year of the decree'                 => [2025, '2025-10-25'],
            'later year'                         => [2027, '2027-10-25'],
        ];
    }

    public function testMarieLeonieParadisIsASaintInCanadaFrom2025(): void
    {
        // She was canonized on 20 October 2024. In 2025, 4 May is a Sunday.
        $before = $this->eventsForNation('CA', 2024);
        $after  = $this->eventsForNation('CA', 2026);

        self::assertArrayHasKey('BlMarieLeonieParadis', $before);
        self::assertArrayNotHasKey('StMarieLeonieParadis', $before);
        self::assertArrayHasKey('StMarieLeonieParadis', $after);
        self::assertArrayNotHasKey('BlMarieLeonieParadis', $after);
    }
}
