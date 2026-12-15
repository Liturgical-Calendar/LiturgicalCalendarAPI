<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsByCycle;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A weekday or sanctorale entry whose readings depend on the Sunday cycle is served the readings of the year
 * the event falls in, and is served them flat.
 *
 * The Ordo Lectionum Missae gives a handful of such entries: Monday of week 18 of Ordinary Time reads in Year A
 * the gospel the Sunday just read in Years B and C; the Transfiguration has a gospel of its own in each year.
 * The lectionary stores them as `year_a`, `year_b` and `year_c` (CommonDef.json `ReadingsByCycle`).
 *
 * The year is that of the LITURGICAL year, which begins on the First Sunday of Advent: Monday of the 1st week
 * of Advent in civil 2025 (1 December) is in Year A, the one in civil 2027 (29 November) in Year C. The two
 * Advent rows below are what pins that boundary, and the `LITURGICAL` year-type row the splice of two runs.
 *
 * The lectionary is a process-wide static loaded in whatever locale the first calendar of the run asked for,
 * so this class pins it to English, as VigilMassReadingsTest does.
 */
#[CoversClass(CalendarHandler::class)]
#[CoversClass(LiturgicalEventCollection::class)]
#[CoversClass(ReadingsGeneralRoman::class)]
#[CoversClass(ReadingsMap::class)]
#[CoversClass(ReadingsByCycle::class)]
final class ReadingsByCycleCalendarTest extends AbstractHandlerTestCase
{
    /** @var array<string, array{events: array<string, array<mixed>>, raw: string}> */
    private static array $calendars = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman('en');
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE);
    }

    /**
     * Civil 2026 is Year A until Advent, 2027 Year B, 2028 Year C. Calendars are civil years unless a row says
     * `/LITURGICAL` (the API's default year type is LITURGICAL, so the request always names one).
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function cycleProvider(): array
    {
        return [
            'OrdWeekday18Monday, Year A'               => ['2026', 'OrdWeekday18Monday', 'gospel', 'Matthew 14:22-36'],
            'OrdWeekday18Monday, Year B'               => ['2027', 'OrdWeekday18Monday', 'gospel', 'Matthew 14:13-21'],
            'OrdWeekday18Monday, Year C'               => ['2028', 'OrdWeekday18Monday', 'gospel', 'Matthew 14:13-21'],
            'Transfiguration, Year A (Thursday)'       => ['2026', 'Transfiguration', 'gospel', 'Matthew 17:1-9'],
            'Transfiguration, Year B (Friday)'         => ['2027', 'Transfiguration', 'gospel', 'Mark 9:2-10'],
            'Transfiguration, Year C (Sunday)'         => ['2028', 'Transfiguration', 'gospel', 'Luke 9:28b-36'],
            'EasterWeekday4Monday, Year A'             => ['2026', 'EasterWeekday4Monday', 'gospel', 'John 10:11-18'],
            'EasterWeekday4Monday, Year B'             => ['2027', 'EasterWeekday4Monday', 'gospel', 'John 10:1-10'],
            'LentWeekday5Monday, Year A'               => ['2026', 'LentWeekday5Monday', 'gospel', 'John 8:1-11'],
            'LentWeekday5Monday, Year C'               => ['2028', 'LentWeekday5Monday', 'gospel', 'John 8:12-20'],
            'AdventWeekday1Monday, civil 2025: A'      => ['2025', 'AdventWeekday1Monday', 'first_reading', 'Isaiah 4:2-6'],
            'AdventWeekday1Monday, civil 2027: C'      => ['2027', 'AdventWeekday1Monday', 'first_reading', 'Isaiah 2:1-5'],
            'AdventWeekday1Monday, liturgical 2026: A' => ['2026/LITURGICAL', 'AdventWeekday1Monday', 'first_reading', 'Isaiah 4:2-6'],
        ];
    }

    #[DataProvider('cycleProvider')]
    public function testTheReadingsOfTheEventsSundayCycleAreServed(string $year, string $eventKey, string $field, string $expected): void
    {
        $events = self::calendar($this, $year)['events'];

        self::assertArrayHasKey($eventKey, $events, "{$eventKey} is not in the {$year} calendar");
        $readings = $events[$eventKey]['readings'] ?? null;
        self::assertIsArray($readings, "{$eventKey} has no readings in {$year}");
        self::assertSame($expected, $readings[$field] ?? null, "{$eventKey} {$field} in {$year}");
    }

    /**
     * Output stays flat: the cycle wrapper is resolved, never passed through.
     */
    #[DataProvider('yearProvider')]
    public function testTheCycleWrapperNeverReachesOutput(string $year): void
    {
        $calendar = self::calendar($this, $year);

        foreach (array_keys(ReadingsByCycle::CYCLES) as $cycle) {
            self::assertStringNotContainsString('"' . ReadingsByCycle::CYCLES[$cycle] . '"', $calendar['raw'], "the {$year} calendar leaks a cycle key");
        }
        foreach (['OrdWeekday18Monday', 'Transfiguration'] as $eventKey) {
            $readings = $calendar['events'][$eventKey]['readings'] ?? null;
            self::assertIsArray($readings);
            foreach ($readings as $field => $value) {
                self::assertIsString($value, "{$eventKey}.{$field} in {$year} is not a flat reading");
            }
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function yearProvider(): array
    {
        return ['2026' => ['2026'], '2027' => ['2027'], '2028' => ['2028']];
    }

    /**
     * @return array{events: array<string, array<mixed>>, raw: string}
     */
    private static function calendar(self $test, string $year): array
    {
        if (isset(self::$calendars[$year])) {
            return self::$calendars[$year];
        }

        [$civilYear, $yearType] = array_pad(explode('/', $year), 2, 'CIVIL');
        $query                  = 'locale=en&year_type=' . $yearType;

        // Router::isLocalhost() bypasses the engine cache, so the calendar is calculated by the code under test.
        $hadServerName          = array_key_exists('SERVER_NAME', $_SERVER);
        $savedServerName        = $_SERVER['SERVER_NAME'] ?? null;
        $_SERVER['SERVER_NAME'] = 'localhost';
        try {
            $handler = new CalendarHandler([$civilYear]);
            $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
            $response = $handler->handle($test->requestFor('GET', "/calendar/{$civilYear}?{$query}", ['Accept' => 'application/json']));
        } finally {
            if ($hadServerName) {
                $_SERVER['SERVER_NAME'] = $savedServerName;
            } else {
                unset($_SERVER['SERVER_NAME']);
            }
        }
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Calculation', $response->getHeaderLine('X-LitCal-Generated'), 'the calendar must be calculated, not served from a cache');

        $raw  = (string) $response->getBody();
        $body = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['litcal'] ?? null);
        $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            $events[$event['event_key']] = $event;
        }

        return self::$calendars[$year] = ['events' => $events, 'raw' => $raw];
    }
}
