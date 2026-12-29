<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EventsHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the national calendars of Botswana and Eswatini, which share the proper calendar of the Southern African Catholic
 * Bishops' Conference (SACBC) with South Africa through the wider region `southern-africa` (#1271).
 *
 * The SACBC Ordo for 2026-2027 prints the proper calendar for "Botswana, South Africa and Eswatini" (pp. 29-30), and an
 * appendix for May 2026 "in the dioceses of Gaborone, Francistown and Manzini" (pp. 280-284): there the Ascension is on
 * Thursday 14 May 2026, marked ✠ as Sundays are, and taken here as a holy day of obligation, and 17 May is the Seventh
 * Sunday of Easter. South Africa keeps the Ascension on the Sunday ({@see CalendarNationSouthAfricaTest}).
 */
final class CalendarNationBotswanaEswatiniTest extends AbstractHandlerTestCase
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
    private function eventsOf(string $nation, int $year): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());

        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal'] ?? null);
        self::assertIsArray($decoded['settings'] ?? null);
        self::assertSame("en_{$nation}", $decoded['settings']['locale'] ?? null);

        /** @var array<string,array<string,mixed>> $events */
        $events = array_column($decoded['litcal'], null, 'event_key');
        return $events;
    }

    private static function dateOf(mixed $event): string
    {
        self::assertIsArray($event);
        self::assertIsString($event['date'] ?? null);
        return substr($event['date'], 0, 10);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function nations(): array
    {
        return [
            'Botswana' => ['BW'],
            'Eswatini' => ['SZ'],
        ];
    }

    #[DataProvider('nations')]
    public function testTheAscensionIsOnThursdayAndAHolyDayOfObligation(string $nation): void
    {
        $events = $this->eventsOf($nation, 2026);

        self::assertSame('2026-05-14', self::dateOf($events['Ascension'] ?? null));
        self::assertTrue($events['Ascension']['holy_day_of_obligation'] ?? null);
        self::assertSame('2026-05-17', self::dateOf($events['Easter7'] ?? null));
    }

    /**
     * The proper calendar of the Conference, as the Ordo prints it on pp. 29-30, a sample of each grade.
     *
     * @return array<string,array{string,string,int,string,LitGrade}>
     */
    public static function properCalendar(): array
    {
        $rows = [];
        foreach (['BW', 'SZ'] as $nation) {
            $rows["{$nation}, Our Lady, Mother of Africa"] = [$nation, 'OurLadyMotherOfAfrica', 2027, '2027-04-30', LitGrade::FEAST];
            $rows["{$nation}, St Daniel Comboni"]          = [$nation, 'StDanielComboni', 2026, '2026-10-10', LitGrade::MEMORIAL];
            $rows["{$nation}, Bl Benedict Daswa"]          = [$nation, 'BlBenedictDaswa', 2027, '2027-02-01', LitGrade::MEMORIAL];
            $rows["{$nation}, St Adrian of Canterbury"]    = [$nation, 'StAdrianOfCanterbury', 2027, '2027-01-09', LitGrade::MEMORIAL_OPT];
            $rows["{$nation}, St Pius V"]                  = [$nation, 'StPiusV', 2027, '2027-04-28', LitGrade::MEMORIAL_OPT];
        }
        return $rows;
    }

    #[DataProvider('properCalendar')]
    public function testTheProperCalendarOfTheConference(string $nation, string $key, int $year, string $date, LitGrade $grade): void
    {
        $events = $this->eventsOf($nation, $year);

        self::assertArrayHasKey($key, $events);
        self::assertSame($date, self::dateOf($events[$key]));
        self::assertSame($grade->value, $events[$key]['grade'] ?? null);
    }

    #[DataProvider('nations')]
    public function testTheAssumptionIsThePatronalFeast(string $nation): void
    {
        $events = $this->eventsOf($nation, 2026);

        self::assertSame(
            'The Assumption of the Blessed Virgin Mary, Patronal Feast of Southern Africa',
            $events['Assumption']['name'] ?? null
        );
    }

    /** The catalog of events is served too, though the wider region moves a celebration (St Pius V). */
    #[DataProvider('nations')]
    public function testTheEventsCatalogIsServed(string $nation): void
    {
        $response = ( new EventsHandler(['nation', $nation]) )
            ->handle($this->requestFor('GET', "/events/nation/{$nation}", ['Accept' => 'application/json', 'Accept-Language' => "en-{$nation}"]));

        self::assertSame(200, $response->getStatusCode());
        $decoded = $this->decodeJsonBody($response);
        self::assertIsArray($decoded['litcal_events'] ?? null);
        $grades = array_column($decoded['litcal_events'], 'grade', 'event_key');
        self::assertSame(LitGrade::FEAST->value, $grades['OurLadyMotherOfAfrica'] ?? null);
        self::assertSame(LitGrade::MEMORIAL->value, $grades['BlBenedictDaswa'] ?? null);
    }
}
